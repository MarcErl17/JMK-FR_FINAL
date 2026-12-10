# JMK FR FOODHOUSE - checkout and admin (XAMPP, PHP + MySQL)

**Status: the PHP and SQL have NOT been run.** Do the tests below before relying on them.
All payments are simulated. No money moves and no financial details are collected.

## Setup
1. In phpMyAdmin, **export a backup** of your database first.
2. Rename your old folder in `C:\xampp\htdocs` (keep it), then copy this `JMK_FR` folder there.
3. Start Apache and MySQL.
4. phpMyAdmin > Import `database.sql` (skip if `jmk_fr` already has your accounts).
5. Import `upgrade.sql` (adds columns and tables only).
6. Open **http://localhost/JMK_FR/index.php**
7. If your MySQL login is not `root` with an empty password, edit `includes/config.php`.

If your accounts are in a different database (for example `jmk_fr_foodhouse`), check its `users`
table has a `password_hash` column before pointing `includes/config.php` and `upgrade.sql` at it.

## Administrator account
1. Register a normal account on the Sign Up page.
2. In phpMyAdmin > `jmk_fr` > SQL, run (with that account's email):
   `UPDATE users SET role = 'admin' WHERE email = 'you@example.com';`
3. Log out and log in again. An **Admin** link appears in the navigation.

Nobody can choose the admin role from the website.

## Tests
Use a second browser (or a private window) for the customer while you stay logged in as admin.

| Test | Expected |
|---|---|
| Add items, open Cart | Badge count matches; Proceed to Checkout shows |
| Checkout while logged out | Sent to login, then back to checkout |
| COD with Delivery | Confirmation page; payment Unpaid, order Pending; cart empties |
| Cash on Pickup with Store Pickup | No address needed; payment Unpaid |
| GCash demo | Payment Pending until Confirm Demo Payment, then Paid with DEMO- reference |
| Card demo, click Pay later | Stays Pending; Complete Demo Payment shows on the order |
| Double-click Place Order, or go Back and resubmit | Only one order |
| Bad contact number / empty address | Error shown, nothing saved |
| Customer opens `admin.php` | 403 |
| Customer opens another customer's `order.php?no=...` | Order not found |
| Admin sets order status and payment Paid | Customer's Order History shows both |
| Dashboard | Counts match phpMyAdmin; sales = paid, non-cancelled orders |

## Notes
- Products live in `includes/products.php`. Change names and prices there.
- The `.html` pages now redirect to the `.php` pages.
- Originals are in `_legacy_backup/` (blocked from the browser), including the old `api/` login
  and the older nested `JMK_FR/JMK_FR` copy.
