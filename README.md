# Adeeb Medical Store

Adeeb Medical Store is a PHP/MySQL medical-store web application with a customer
storefront and a separate administrator panel. It uses PHP, MySQL/MariaDB, PDO,
HTML, CSS, JavaScript, Bootstrap, and Font Awesome.

> GitHub is a source-code host, not a PHP runtime. To run this application online,
> deploy it to a PHP + MySQL hosting provider. GitHub Pages cannot execute PHP.

## Features

- Database-driven homepage, category and product browsing, search and filtering
- Product details, price/discount display, stock and expiry checks
- Customer registration, login, profile, order history and wishlist
- Session/database cart, checkout and Cash on Delivery
- Admin dashboard, product/category management, stock and order management
- Customer management, store settings, homepage slides and testimonials
- Contact messages and administrative content pages
- Prepared PDO statements, password hashing, CSRF checks and session-based access control

## Requirements

- PHP 8.1+ (the source is syntax-checked with PHP 8.4 CLI)
- MySQL 8+ or compatible MariaDB (the project was originally developed with XAMPP/MariaDB)
- Apache with `mod_rewrite` and `.htaccess` support enabled
- PHP extensions: PDO MySQL, fileinfo, mbstring, and GD where image processing is used

## Local setup (XAMPP on Windows)

1. Extract/copy this project folder to `C:\xampp\htdocs\medicare`.
2. Start Apache and MySQL from XAMPP.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`.
4. Create a new database named `medicare_db` (collation `utf8mb4_unicode_ci`).
5. Select that new database and import `database.sql`.
   - The export creates the database if it does not exist and does **not** drop an existing database.
   - Import into a fresh database for a clean demo setup. Re-importing the seed data into an already populated database may create duplicate-key errors.
6. Copy `config/db.example.php` to `config/db.local.php` and set your local database credentials. `db.local.php` is ignored by Git.
   - XAMPP default is usually host `localhost`, user `root`, blank password.
   - For a non-local server, use environment variables `MEDICARE_DB_HOST`, `MEDICARE_DB_NAME`, `MEDICARE_DB_USER`, and `MEDICARE_DB_PASS`.
7. Open `http://localhost/medicare/`.

## Create the first administrator

The database export intentionally contains **no default admin account or password**.

In PowerShell, set a strong unique password and run the CLI utility from the project folder:

```powershell
$env:MEDICARE_ADMIN_PASSWORD = Read-Host "Choose a strong admin password"
php database/create-admin.php "Store Administrator" admin@your-domain.example
Remove-Item Env:MEDICARE_ADMIN_PASSWORD
```

Use your own email address. The password must be at least 12 characters. The utility only runs under PHP CLI and stores a `password_hash()` result.

Then sign in at `http://localhost/medicare/admin/login.php`.

## Database and sample content

`database.sql` contains the schema, constraints, indexes, store settings, sample catalog/categories and homepage slide content. It excludes seeded administrator/customer accounts, personal-looking customer records, sample orders, contact messages and testimonial records. Create the first admin with the CLI utility above. The seeded store phone/email are placeholders; replace them in Admin → Store Settings before publishing.

The optional historical `database/phase3_extra.sql` testimonial seed has been removed because it contained fictitious named testimonials and referenced image files that were not included.

## Configuration and deployment

- `config/db.php` reads environment variables and optionally merges `config/db.local.php`.
- Never commit `.env`, `config/db.local.php`, production credentials, private uploads, or real customer data.
- Set `MEDICARE_DEBUG=0` (or leave it unset) on public hosting. Error details are logged, not displayed by default. Enable `MEDICARE_DEBUG=1` only for local debugging.
- Use HTTPS on production so session cookies are marked Secure automatically.
- Create a least-privilege MySQL user for the application; do not use MySQL root in production.
- Review the hosting provider's upload permissions and backup policy.
- Do not deploy the local XAMPP database as a live database.

## Project structure

```text
medicare/
├── index.php, products.php, product-details.php, about.php, contact.php, info.php
├── user/                 Customer account, cart, checkout and order pages
├── admin/                Admin pages and shared admin components
├── ajax/                 Cart, wishlist and search endpoints
├── config/               App and database configuration
├── includes/              Shared helpers, header and footer
├── database.sql           Schema and clean demo catalog seed
├── database/              CLI admin setup utility
└── assets/                CSS, JavaScript, images and upload directories
```

## Screenshots

Add screenshots of the homepage, product listing/details, customer checkout,
admin login and admin dashboard here before publishing the repository.

## Verification status

See `DEPLOYMENT_AUDIT.md` for the checks performed on the supplied project archive,
environment limitations, and remaining deployment steps.
