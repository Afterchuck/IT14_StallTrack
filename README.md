# StallTrack

StallTrack is a public market management system for managing vendors, stalls,
rental contracts, billing, payment submissions, announcements, and support
requests.

## Main Features

- **Admin:** manage vendors, stalls, rental contracts, bills, collections,
  announcements, reports, and support requests.
- **Vendor:** view the dashboard, stall and lease details, outstanding bills,
  payment history, notices, and support information; submit payments using
  E-Wallet or Maya and view receipts.
- **Collector:** view assigned rental information and collection details.

## Vendor and Stall Updates

- Admins can import vendors and stalls from CSV using downloadable templates.
  Vendor imports create vendor accounts; stall numbers are generated during
  import, and monthly stall rates are calculated from the dimensions and rate
  per square meter.
- Vendor and stall management pages include updated forms and workflows for
  managing those records.
- Vendors can submit payment details and view submission receipts. Submissions
  remain pending until Market Administration reviews them.
- Imported vendor accounts are prompted to set a password the first time they
  sign in.
- Vendor and stall demo seeders run only in local and testing environments. The
  cleanup migration removes matching demo records that have no linked rental,
  billing, payment, or support history.

Vendor payment submissions remain pending until Market Administration reviews
them. Use only official payment instructions provided by Market Administration;
the application does not process transfers or provide a real merchant QR code.

## Technology

- PHP 8.3 or newer
- Laravel 13
- MySQL
- Blade
- Tailwind CSS 4
- Vite

## Requirements

- PHP and Composer
- Node.js and npm
- MySQL running through Laragon

## Local Installation

1. Install PHP and JavaScript dependencies:

   ```bash
   composer install
   npm install
   ```

2. Copy `.env.example` to `.env` and set the database credentials for your local
   MySQL account. Create a MySQL database named `stalltrack` in Laragon or
   phpMyAdmin.

   PowerShell command to copy the environment template:

   ```powershell
   Copy-Item .env.example .env
   ```

3. Generate the application key, create the tables, and build frontend assets:

   ```bash
   php artisan key:generate
   php artisan migrate --seed
   npm run build
   ```

4. Run the app locally. Start each command in a separate terminal:

   ```bash
   php artisan serve
   ```

   ```bash
   npm run dev
   ```

5. Open `http://127.0.0.1:8000` in a browser.

## Useful Commands

```bash
php artisan route:list
php artisan test
vendor/bin/pint --dirty --format agent
```

## Project Structure

```text
app/Http/Controllers/   Application controllers
app/Models/             Eloquent models
database/migrations/    Database schema
database/seeders/       Local seed data
resources/views/admin/  Admin pages
resources/views/vendor/ Vendor pages
resources/views/Collector/ Collector pages
routes/web.php          Web routes and access restrictions
```

## Configuration and Security

- Keep `.env` local and do not commit database passwords, application keys, or
  private payment details.
- Configure the local MySQL database name, username, and password in `.env`.
- Use only local demo accounts created by the seeders for development. Never
  use demo credentials in a production environment.
