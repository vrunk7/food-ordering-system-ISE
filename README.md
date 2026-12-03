# Food Ordering System (ByteBite): Refactored & Extended

A web-based food ordering application written in **plain PHP 8.1+, MySQL (PDO), HTML/CSS and vanilla JavaScript**. Customers browse the menu, keep a cart, apply promo codes, place and manage orders; administrators run the menu, orders, customers and reports.

This repository is a student refactoring and enhancement of the open-source project
[ByteBiteDev/food-ordering-system](https://github.com/ByteBiteDev/food-ordering-system)
(baseline commit `3955c21`). Credit for the original application goes to its authors.
No frameworks, Composer or npm packages are used.

## Table of contents
1. [Features](#features)
2. [What we changed](#what-we-changed)
3. [Requirements](#requirements)
4. [Setup](#setup)
5. [Running the app](#running-the-app)
6. [Running the tests](#running-the-tests)
7. [Menu API](#menu-api)
8. [Order status workflow](#order-status-workflow)
9. [Folder structure](#folder-structure)
10. [Database](#database)
11. [Security notes](#security-notes)
12. [Troubleshooting](#troubleshooting)
13. [Team and credits](#team-and-credits)

## Features

**Customers**
- Browse foods by category, search, view details; sold-out dishes show **Out of Stock** and cannot be added
- Cart saved in the database for logged-in users (kept after logout) and merged with the guest cart at login
- **Promo codes** validated against a `coupons` table; discount saved on the order
- Checkout with delivery details (pre-filled from the profile and default saved address)
- Order page with full price breakdown; **Cancel** (only while `Pending`) and **Re-order**
- Profile area: edit profile with photo, saved addresses, favourites, order history, security (password change, login activity)
- **Notifications** page with Mark as Read

**Administrators**
- Dashboard with revenue and order counts; dark/light theme
- Category, food (with **Available / Out of Stock** switch), order, customer and report management
- **Valid status workflow** for orders, with a customer notification and an audit-log entry on each change
- Customer suspension (suspended customers cannot sign in)
- Settings: currency symbol (applied everywhere) and minimum order amount
- **Audit log** viewer, **Export Sales CSV**, **Print Receipt**

**Developer**
- Shared pricing module (`backend/includes/pricing_helper.php`), one calculation for cart, checkout and saved order
- Read-only JSON menu API, standalone test runner (no PHPUnit), idempotent migration script
- CSRF tokens on all forms, PDO prepared statements everywhere, real credentials kept out of git

## What we changed

| Area | Summary | Main files |
|---|---|---|
| Checkout and orders | Shared pricing module, promo codes, cancel, re-order, persistent cart | `backend/includes/pricing_helper.php`, `backend/includes/cart.php`, `frontend/pages/cart.php`, `checkout.php`, `orders.php` |
| Admin operations | Availability switch, valid status steps, notifications and audit entries, CSV export, print receipt | `backend/admin/foods.php`, `food_edit.php`, `orders.php`, `order_edit.php`, `reports.php` |
| Architecture and quality | Notifications page, audit-log viewer, menu API, tests, config cleanup | `frontend/profile/notifications.php`, `backend/admin/audit_logs.php`, `api/menu.php`, `tests/run_tests.php` |
| Integration | Working admin and profile areas (routing, styles, scripts, database support), currency setting, minimum order, customer suspension, dark mode, fixes | `admin/`, `profile/`, `assets/admin/`, `assets/profile/`, `backend/database/migrate.php` |

## Requirements
- **PHP 8.1 or newer** with the `pdo_mysql`, `mbstring` and `fileinfo` extensions enabled
- **MySQL 5.7+** or **MariaDB 10.2+**
- A browser. Any of: PHP's built-in server, XAMPP/Laragon (Apache), or Nginx

## Setup

1. **Get the code**
   ```bash
   git clone <your-repository-url>
   cd food-ordering-system
   ```

2. **Create your local config** (this file is git-ignored and holds your own password)
   ```bash
   # Windows
   copy backend\config\config.example.php backend\config\config.php
   # macOS / Linux
   cp backend/config/config.example.php backend/config/config.php
   ```
   Open `backend/config/config.php` and set `DB_USER` and `DB_PASS`. Keep `DB_NAME` as `food_ordering`, or change it to match the database you create next.

3. **Create an empty database**
   ```sql
   CREATE DATABASE food_ordering CHARACTER SET utf8mb4;
   ```

4. **Start the server** (from the project folder, see [Running the app](#running-the-app))

5. **Run setup once.** Open `http://localhost:8000/setup.php`, enter the admin name, email, phone and a password of at least 8 characters, keep *Import seed data* ticked, and submit. It creates the base tables, sample categories and foods, and the admin account, then writes `setup.lock`. (The form pre-fills a default admin email and password. Change them.)

6. **Apply the enhancement migration** (safe to run any number of times):
   ```bash
   php backend/database/migrate.php
   ```
   It adds what the new features need: `foods.is_available`, `orders.coupon_code`, `orders.discount_amount`, `users.status/avatar/bio`, and the `coupons`, `notifications`, `audit_logs`, `settings`, `addresses`, `favorites` and `login_activity` tables. It also adds two sample promo codes: **`WELCOME10`** (10%) and **`SAVE20`** (20%).

7. **Set the currency.** Sign in as admin and open **Admin > Settings**. Set the currency symbol (for example `₹`) and, if you like, a minimum order amount.

## Running the app

**PHP built-in server (simplest)**
```bash
php -S localhost:8000
```
- Storefront: <http://localhost:8000/>
- Admin: <http://localhost:8000/admin/index.php> (sign in with the admin account from setup)
- Customer profile: <http://localhost:8000/profile/index.php> (after registering a customer)

**XAMPP / Laragon (Apache)**: copy the folder into `htdocs` (or `www`) and open `http://localhost/food-ordering-system/`.

Always open the site through the root URLs above, not through `backend/` or `frontend/` paths.

## Running the tests
```bash
php tests/run_tests.php
```
Standalone script (no PHPUnit). It checks the discount maths (0%, 100%, rounding, out-of-range percentages) and the order status transition rules. A test shows `SKIP` if the function it needs is not loaded.

## Menu API
Read-only JSON of the foods that are active and available.

```
GET /api/menu.php
GET /api/menu.php?category_id=2
```
Response shape (values are illustrative):
```json
{
  "count": 1,
  "items": [
    { "id": 7, "name": "Example Dish", "description": "...", "price": 250.00,
      "category": "Mains", "image_url": "/uploads/foods/example.jpg" }
  ]
}
```
Other HTTP methods return `405`. Errors return `500` with a generic message.

## Order status workflow
`Pending → Preparing → Out for Delivery → Delivered`, or `Cancelled`.
- Steps cannot be skipped or reversed; `Delivered` and `Cancelled` are final.
- A customer can cancel only their own order while it is `Pending`.
- Each admin status change writes a customer notification and an audit-log row.
- The old status name `Completed` is still counted as `Delivered` in dashboards and filters.

## Folder structure
```
food-ordering-system/
├── index.php, cart.php, checkout.php, orders.php ...   # root entry points (clean URLs), each forwards to frontend/pages/
├── setup.php                      # first-run setup (schema, seed, admin account)
├── seed_20_foods.php              # optional extra sample foods
├── admin/                         # one-line forwarding files -> backend/admin/*   (NEW)
├── profile/                       # one-line forwarding files -> frontend/profile/* (NEW)
├── api/
│   └── menu.php                   # read-only JSON menu API                         (NEW)
├── tests/
│   └── run_tests.php              # standalone tests                                (NEW)
├── backend/
│   ├── admin/                     # admin pages: dashboard, foods, orders, reports, customers, settings, audit_logs
│   │   └── includes/              # admin header, sidebar, footer
│   ├── config/
│   │   ├── config.example.php     # template with placeholders (committed)          (NEW)
│   │   ├── config.php             # your real settings (git-ignored)
│   │   └── db.php                 # PDO connection
│   ├── database/
│   │   ├── schema.sql, seed.sql   # base tables and sample data (used by setup.php)
│   │   ├── user_schema.sql, admin_schema.sql   # original extra tables
│   │   └── migrate.php            # idempotent migration for the enhancements       (NEW)
│   ├── endpoints/                 # AJAX endpoints (favourites, payment)
│   ├── includes/                  # shared helpers
│   │   ├── auth.php, csrf.php, flash.php, init.php, layout_top.php, layout_bottom.php
│   │   ├── functions.php          # helpers incl. money(), calculate_discount(), status rules
│   │   ├── cart.php               # session + database cart, cancel order, re-order
│   │   └── pricing_helper.php     # shared price, coupon and total calculation      (NEW)
│   └── bootstrap.php
├── frontend/
│   ├── pages/                     # storefront pages
│   ├── profile/                   # customer profile pages (+ includes/)
│   └── bootstrap.php
├── assets/
│   ├── css/style.css, js/         # storefront styles and scripts
│   ├── admin/{css,js}/            # admin styles and scripts
│   ├── profile/{css,js}/          # profile styles and scripts
│   └── img/
└── uploads/                       # food images and profile photos (created on first upload)
```
The `backend/scratch/` development scripts were removed.

## Database
Base tables (from `schema.sql`): `users`, `categories`, `foods`, `orders`, `order_items`, `food_reviews`, `cart`.

Added or changed by `migrate.php`:

| Change | Purpose |
|---|---|
| `foods.is_available` | In stock / Out of Stock, separate from `foods.status` (active or deleted) |
| `orders.coupon_code`, `orders.discount_amount` | Promo code and discount saved with each order |
| `coupons` (`id, code, discount_percent, is_active, expires_at`) | Promo codes |
| `notifications` (`id, user_id, order_id, message, is_read, created_at`) | Customer notifications |
| `audit_logs` (`id, admin_id, action, target_table, target_id, details, created_at`) | Admin action history |
| `users.status`, `avatar`, `bio` | Suspension flag (1 active, 0 suspended), profile photo, notes |
| `settings` | Currency symbol, minimum order, site name, contact email |
| `addresses`, `favorites`, `login_activity` | Profile features |

## Security notes
- Every form carries a CSRF token and is verified server-side; state-changing actions are POST only.
- All SQL uses PDO prepared statements; output is escaped with `e()`.
- Passwords are hashed with `password_hash`.
- Cancel checks the order owner and status inside the UPDATE statement.
- Uploaded photos are limited to JPG, PNG or WEBP, 2 MB, and must be real images.
- `backend/config/config.php`, `.env` and `setup.lock` are git-ignored. Never commit real credentials.

## Troubleshooting

| Problem | Fix |
|---|---|
| Blank page or `Unknown column` / `Table doesn't exist` | Run `php backend/database/migrate.php` |
| `Setup is locked` | Setup already ran. Delete `setup.lock` only if you want to re-run it on an empty database |
| Pages look unstyled or links 404 | Use the root URL (`/`, `/admin/index.php`, `/profile/index.php`), not `backend/` or `frontend/` paths |
| `Class "Pdo\Mysql" not found` | Your PHP is older than 8.4. In `backend/config/db.php`, use `PDO::MYSQL_ATTR_INIT_COMMAND` instead of `Pdo\Mysql::ATTR_INIT_COMMAND` |
| `Access denied for user` | Check `DB_USER` and `DB_PASS` in `backend/config/config.php` |
| Photos or food images do not save | Make sure the `uploads/` folder is writable by the web server |
| Promo code says it does not exist | Run the migration (it inserts `WELCOME10` and `SAVE20`) |
| Currency looks wrong | Set it in **Admin > Settings** |

## Team and credits

| Member | UID | Role |
|---|---|---|
| Varun Kumaresan | 2026510001 | Customer checkout and order features; team lead and integration |
| Saniya Ahuja | 2026510003 | Admin operations and reporting |
| Ruchit Ahuja | 2026510002 | Architecture, notifications, security cleanup and testing |

Original application: [ByteBiteDev/food-ordering-system](https://github.com/ByteBiteDev/food-ordering-system), see that repository for its authors and license terms. Our changes are the work described above. An AI assistant (Claude) was used for code review, debugging and documentation.
