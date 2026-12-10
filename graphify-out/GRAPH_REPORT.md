# Graph Report - JMK_FR  (2026-12-10)

## Corpus Check
- 71 files · ~53,941 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 9 file(s) not represented in the graph (top: (none) 7, .conf 1, .ini 1)

## Summary
- 292 nodes · 488 edges · 63 communities (13 shown, 50 thin omitted)
- Extraction: 87% EXTRACTED · 13% INFERRED · 0% AMBIGUOUS · INFERRED: 65 edges (avg confidence: 0.85)
- Token cost: 0 input · 0 output

## Graph Freshness
- Built from commit: `ddb1adb3`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- assets/js/auth.js
- Auth Initialization
- Auth Initialization
- Secure PHP Session
- Secure PHP Session
- Cart Management
- Order Summary
- backup-jmk-fr.sh
- Cart Management
- Cart Management
- restore-jmk-fr.sh
- Legacy Modal
- Modal System
- Checkout Process
- includes/cart.php
- Legacy API Config
- API Config
- Cart Render
- Legacy Cart

## God Nodes (most connected - your core abstractions)
1. `initSignup()` - 15 edges
2. `initSignup()` - 15 edges
3. `initLogin()` - 12 edges
4. `initLogin()` - 12 edges
5. `session_start_secure()` - 12 edges
6. `db()` - 12 edges
7. `session_start_secure()` - 12 edges
8. `boot()` - 9 edges
9. `boot()` - 9 edges
10. `flash()` - 8 edges

## Surprising Connections (you probably didn't know these)
- `page_header()` --calls--> `e()`  [INFERRED]
  includes/shop.php → includes/auth.php
- `is_admin()` --calls--> `app_log_exception()`  [INFERRED]
  includes/auth.php → includes/db.php
- `is_admin()` --calls--> `db()`  [INFERRED]
  includes/auth.php → includes/db.php
- `is_https()` --calls--> `app_config()`  [INFERRED]
  includes/auth.php → includes/db.php
- `login_is_locked()` --calls--> `app_config()`  [INFERRED]
  includes/auth.php → includes/db.php

## Import Cycles
- None detected.

## Communities (63 total, 50 thin omitted)

### Community 0 - "assets/js/auth.js"
Cohesion: 0.83
Nodes (3): byId(), wirePasswordToggles(), wireStrengthMeter()

### Community 2 - "Auth Initialization"
Cohesion: 0.14
Nodes (33): boot(), busy(), call(), currentUser(), el(), firstName(), flash(), init() (+25 more)

### Community 3 - "Auth Initialization"
Cohesion: 0.14
Nodes (33): boot(), busy(), call(), currentUser(), el(), firstName(), flash(), init() (+25 more)

### Community 4 - "Secure PHP Session"
Cohesion: 0.12
Nodes (34): auth_boot(), client_ip(), csrf_field(), csrf_token(), csrf_verify(), current_user(), flash_get(), flash_set() (+26 more)

### Community 5 - "Secure PHP Session"
Cohesion: 0.14
Nodes (26): auth_boot(), client_ip(), csrf_field(), csrf_token(), csrf_verify(), current_user(), e(), flash_get() (+18 more)

### Community 6 - "Cart Management"
Cohesion: 0.32
Nodes (7): addToCart(), cartAjax(), changeQty(), clearCart(), removeItem(), showLoginRequired(), updateBadge()

### Community 7 - "Order Summary"
Cohesion: 0.31
Nodes (8): e(), badge(), find_order(), fmt_datetime(), must_db(), order_summary(), page_header(), peso()

### Community 9 - "Cart Management"
Cohesion: 0.42
Nodes (8): addToCart(), changeQty(), clearCart(), count(), getCart(), removeItem(), saveCart(), updateBadge()

### Community 10 - "Cart Management"
Cohesion: 0.42
Nodes (8): addToCart(), changeQty(), clearCart(), count(), getCart(), removeItem(), saveCart(), updateBadge()

### Community 12 - "Legacy Modal"
Cohesion: 0.36
Nodes (4): clear(), open(), show(), switchTo()

### Community 13 - "Modal System"
Cohesion: 0.36
Nodes (4): clear(), open(), show(), switchTo()

### Community 14 - "Checkout Process"
Cohesion: 0.53
Nodes (4): button(), cart(), cell(), render()

### Community 16 - "includes/cart.php"
Cohesion: 0.51
Nodes (10): cart_add_item(), cart_clear(), cart_current_user(), cart_get_items(), cart_header_json(), cart_is_ajax(), cart_remove_item(), cart_unauth_response() (+2 more)

## Knowledge Gaps
- **50 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `e()` connect `Order Summary` to `Secure PHP Session`?**
  _High betweenness centrality (0.010) - this node is a cross-community bridge._
- **Are the 5 inferred relationships involving `initSignup()` (e.g. with `checkEmail()` and `checkName()`) actually correct?**
  _`initSignup()` has 5 INFERRED edges - model-reasoned connections that need verification._
- **Should `Auth Initialization` be split into smaller, more focused modules?**
  _Cohesion score 0.14285714285714285 - nodes in this community are weakly interconnected._
- **Are the 5 inferred relationships involving `initSignup()` (e.g. with `checkEmail()` and `checkName()`) actually correct?**
  _`initSignup()` has 5 INFERRED edges - model-reasoned connections that need verification._
- **Should `Auth Initialization` be split into smaller, more focused modules?**
  _Cohesion score 0.14285714285714285 - nodes in this community are weakly interconnected._
- **Should `Secure PHP Session` be split into smaller, more focused modules?**
  _Cohesion score 0.11666666666666667 - nodes in this community are weakly interconnected._
- **Should `Secure PHP Session` be split into smaller, more focused modules?**
  _Cohesion score 0.13978494623655913 - nodes in this community are weakly interconnected._