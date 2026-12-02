STALLTRACK SYSTEM GUIDE
=======================

StallTrack is a public market management system for managing vendors, stalls,
rental contracts, billing, collections, announcements, and support requests.


SYSTEM TECHNOLOGY
-----------------
- PHP 8.3 or newer
- Laravel 13
- Blade templates
- Tailwind CSS 4
- Vite
- Eloquent ORM
- PHPUnit


USER ROLES
----------

ADMIN
Admins can access the market management system, including:
- Admin dashboard and market overview
- Vendor registration, approval, editing, and deletion
- Stall creation and management
- Rental contract management
- Bills and payment collections
- Rental billing and bill notifications
- Due-date monitoring
- Reports and activity logs
- Announcements
- Vendor support requests
- Vendor payment history

VENDOR
Approved vendors can access:
- Vendor dashboard
- Assigned stall information
- Outstanding bills
- Payment submission
- Payment history and receipts
- Announcements
- Support requests
- Notifications

COLLECTOR
Collectors can access only the collector workspace:
- Collector collections dashboard
- Live assigned-rental roster
- Vendor and stall search
- Daily cash and digital collection totals
- Expected collections due today
- Clickable vendor rows that open a vendor collection detail page
- Live vendor, stall, rental, bill, and payment information
- Fee assessment breakdown
- Black-and-white payment reference QR section
- Recent field collections

Collector accounts cannot access admin or vendor routes. The account must have
the role value "collector" to access the collector dashboard.


MAIN PROJECT FOLDERS
--------------------
routes/web.php                  Web routes and access restrictions
app/Http/Controllers/           Backend controllers
app/Models/                     Database models
app/Services/                   Business services
resources/views/admin/          Admin interface pages
resources/views/vendor/         Vendor interface pages
resources/views/Collector/      Collector interface pages
resources/views/components/     Shared Blade components and layouts
resources/css/app.css           Application styles
resources/js/app.js             Application JavaScript
database/migrations/            Database table definitions
database/seeders/               Database seeders
tests/                          Automated tests


IMPORTANT CONTROLLERS
---------------------
AuthController.php              Login, registration, dashboards, vendors,
                                stalls, rentals, payments, and reports
BillingController.php           Bills, payments, receipts, and reversals
RentalBillingController.php     Rental billing and bill notifications
AdminSupportController.php      Admin support inbox
VendorSupportController.php     Vendor support requests
VendorNotificationController.php Vendor notifications and bill viewing
CollectorController.php         Collector dashboard and vendor collection view


IMPORTANT MODELS
---------------
User.php                        User accounts and roles
Vendor.php                      Vendor records
Stall.php                       Stall records
Rental.php                      Rental contracts
Bill.php                        Bills and outstanding balances
Payment.php                     Payments and receipts
Announcement.php                Market announcements
SupportRequest.php              Support requests
ActivityLog.php                 Activity history


IMPORTANT ROUTES
----------------

AUTHENTICATION
GET  /login                     Login page
POST /login                     Authenticate a user
POST /logout                    Log out
GET  /register                  Vendor registration
GET  /forgot-password           Password reset request

ADMIN
GET  /dashboard                 Admin dashboard
GET  /vendors                   Vendor directory
GET  /stalls                    Stall management
GET  /rentals                   Rental contracts
GET  /payments                  Billing and collections
GET  /rental-billing            Rental billing
GET  /due-dates                 Due-date monitoring
GET  /reports                   Reports and activity logs
GET  /announcements             Announcements
GET  /admin-notifications       Support inbox

VENDOR
GET  /vendor-dashboard          Vendor dashboard
GET  /my-stall                  Assigned stall
GET  /vendor-payments           Payment history
GET  /vendor-support            Support requests
GET  /vendor-notifications      Notifications

COLLECTOR
GET  /collector-dashboard       Collector dashboard
GET  /collector/vendors/{vendor} Vendor collection detail


LATEST COLLECTOR ADDITIONS
--------------------------
The collector workspace now includes a vendor detail workflow:

1. The collector opens /collector-dashboard.
2. The collector clicks a vendor name in the assigned stalls roster.
3. StallTrack opens /collector/vendors/{vendor}.
4. The detail page displays the vendor contact details, active stall, rental
   amount, billing cycle, due date, outstanding balance, and recent payments.
5. The page includes collection method choices for QR Pay, Cash Hand, and
   Cheque.
6. The payment reference QR presentation is intentionally black and white for
   a simple, print-friendly appearance.

The collector pages read live records from the vendors, stalls, rentals, bills,
and payments tables. No temporary vendor names or sample payment amounts are
used in the collector interface.


COLLECTOR ACCESS
---------------
Set the users.role value to:

collector

After logging in, a collector is redirected to /collector-dashboard.
The collector routes use role:collector middleware, so admins, vendors, and
other authenticated users cannot access them.

In local and testing environments, DatabaseSeeder creates this collector
account automatically:

Email: collector@stalltrack.com
Password: collector123

Set DEMO_COLLECTOR_PASSWORD in .env to use a different local password.


INSTALLATION
------------
Requirements:
- PHP 8.3 or newer
- Composer
- Node.js and npm
- MySQL running through Laragon

Install dependencies:

composer install
npm install

Create a MySQL database named `stalltrack` in Laragon/phpMyAdmin, configure the
database credentials in the .env file, then run:

php artisan key:generate
php artisan migrate
npm run build

Start the application locally:

php artisan serve
npm run dev

The project also provides:

composer run setup


TESTING AND FORMATTING
----------------------
Run automated tests:

php artisan test

Format modified PHP files:

vendor/bin/pint --dirty --format agent


PROJECT NOTES
-------------
- Collector pages use live database records instead of temporary hardcoded data.
- The collector payment reference QR presentation is black and white.
- Existing README.md was not modified. This file is the separate system guide.
