# Railway Deployment Notes

The application is plain PHP + SQLite. On Railway, the only stateful part is the
SQLite file, so it must live on a **persistent volume**, not in the application
directory (which is replaced on every deploy).

## Required Railway settings

| Setting | Value |
|---|---|
| Branch | `main` (the branch containing this fix) |
| Volume mount path | `/data` |
| `JMK_DB_PATH` (optional, recommended) | `/data/database.sqlite` |
| `JMK_LOG_STDERR` (optional) | `1` |

`JMK_DB_PATH` is not required: when `includes/config.php` is absent (normal,
because it is gitignored) and `/data` exists, `includes/db.php` uses
`/data/database.sqlite` automatically. Set it explicitly if the volume is mounted
elsewhere. `DB_PATH` and `RAILWAY_VOLUME_MOUNT_PATH` are also accepted.

Do **not** commit `includes/config.php` or `database.sqlite`. Do not upload a
local database over the production volume.

## First deploy and schema initialization

`database.sql` is applied automatically **once**, and only when the database
contains zero application tables. Existing databases are never altered,
recreated, or overwritten.

Watch the deployment log for:

```text
[JMK FR] Initialized new SQLite schema at /data/database.sqlite
```

If the path is something other than `/data/database.sqlite`, the volume is not
mounted where the application expects it. Set `JMK_DB_PATH` to the real mount
path (`<mount>/database.sqlite`) and redeploy/restart.

## Verify the database

If Railway SSH/shell is enabled:

```bash
# from the application root inside the container
php scripts/db-status.php
```

The script is CLI-only (web requests get 404). The output shows the resolved
path, journal mode, tables, row counts, integrity check, and foreign-key check. It prints no user records and does not modify
existing data. On a brand-new empty database it performs the same one-time schema
initialization the application would do on the first request.

If SSH is unavailable, use `railway logs` and filter for `[JMK FR]`, then register
an account and confirm the success message.

## Reset an administrator password

Use the CLI script from the application root inside the Railway container. It
resolves the same database path as the application and changes **only** the one
existing account with the given email.

```bash
php scripts/set-admin-password.php --email=admin@jmkfoodhouse.com
```

It prompts for the new password twice without echoing it. The account must
already exist and have the `admin` role; the role is preserved. The script uses
`password_hash()` and a prepared `UPDATE`, verifies the result with
`password_verify()`, confirms that exactly one row changed, revokes that
account's remember-me tokens, and clears its lockout entries. It never prints or
logs the password or hash.

For a non-interactive run (for example automation), pipe the password on stdin:

```bash
printf '%s\n' 'NewPassword1' | php scripts/set-admin-password.php --email=admin@jmkfoodhouse.com --password-stdin
```

A command containing the password can be stored in shell history, so prefer the
interactive prompt. Use the Railway dashboard's service shell or the CLI
(`railway ssh`) to run it inside the container. If SSH is disabled, enable it or
ask the project owner to run the command. Do not download, edit and re-upload the
live database, and do not replace it with a local copy.

## Verify registration after deployment

1. Open `/signup.php`.
2. Register with a unique username and email.
3. Confirm the “Your account has been created successfully!” message.
4. Log in with the new account.
5. Open `/account.php` and confirm the account page loads.
6. Redeploy/restart the service, then log in again. The account must still exist;
   this proves the volume is persistent.
7. Try registering the same email again; it must be rejected.
8. Check `railway logs` for `[JMK FR] signup failed` or `DB connection failed`.
   Neither should appear during a successful registration.

## Operational cautions

- **Do not** run `database.sql` manually against a database that already has
  users. The file uses `CREATE TABLE IF NOT EXISTS`, but it is intended for a
  new database only.
- **Do not** delete `database.sqlite-wal` or `database.sqlite-shm` while the
  service is running.
- Take a backup before manual changes:

  ```bash
  sqlite3 /data/database.sqlite ".timeout 5000" ".backup '/data/backup-$(date -u +%Y%m%dT%H%M%SZ).sqlite'"
  ```

  Use SQLite's `.backup` while the site is running; copying only the main file
  can miss committed WAL data. Download or copy the backup off the volume.
- SQLite is a single-writer database. This application is sized for low traffic;
  if write contention appears, check for long transactions before changing the
  architecture.

## Logs

On Railway the application sends PHP errors to stderr and the platform captures
them in the service logs. Look for:

- `[JMK FR] DB connection failed` — path, directory existence/writability, and
  whether `pdo_sqlite` is loaded are logged next to it.
- `[JMK FR] signup failed` — exception class, message, and file:line. Passwords,
  hashes, CSRF tokens, and session IDs are never logged.
- `[JMK FR] Database has tables but no users table` — the file is not an
  application database; it is deliberately left untouched.
