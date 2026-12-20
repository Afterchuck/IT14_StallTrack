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
- Payment method configuration for E-Wallet
- Vendor payment submission review and uploaded proof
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
- Official payment QR published by the admin in Payment Methods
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
AdminPaymentMethodController.php E-Wallet settings and QR uploads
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
PaymentChannel.php              Admin-configured e-wallet receiving channels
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
GET  /payment-methods           Configure the E-Wallet receiving channel
PUT  /payment-methods           Save receiving details and QR images
GET  /payments/{payment}/proof  View a submitted payment proof (admin only)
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
6. The page shows the payment QR published by the admin in Payment Methods.
   It is grayed out while Cash Hand is selected.

The collector pages read live records from the vendors, stalls, rentals, bills,
and payments tables. No temporary vendor names or sample payment amounts are
used in the collector interface.


LATEST ADMIN ADDITIONS
----------------------

Collections and billing
~~~~~~~~~~~~~~~~~~~~~~~
- The Collections page summarizes monthly billed amounts, cash and digital
  collections, and overdue balances.
- Admins can search and filter the vendor list by name, stall type, and contract
  status, export the table to CSV, and open a vendor's current bill.
- Payment receipts show the recorded method, status, reference, linked bill, and
  submitted proof when available. Receipt status and bill assignment can be
  filtered separately.
- A manual exception bill form is available for shortened billing periods or
  legacy rentals. Regular rent billing remains in Rental billing.

Payment methods
~~~~~~~~~~~~~~~
- The Payment Methods page is linked from Collections and is restricted to
  admins.
- Admins can enable or disable E-Wallet, set the merchant name, receiving number,
  and payment instructions, and upload a QR image. A QR image is required before
  E-Wallet can be enabled.
- Channel settings are stored in the `payment_channels` table. QR images are
  saved to public storage and previewed on the settings page.

Vendor payment submissions
~~~~~~~~~~~~~~~~~~~~~~~~~~
- Approved vendors can submit a payment against an outstanding bill, select
  Cash or E-Wallet, and upload a payment reference or proof image.
- Submitted payments remain pending until Market Administration reviews them.
- Admins can view submitted proof from the payment receipts table and bill
  detail page, then apply the receipt to its bill to update the paid balance.
  Proof files use private storage and an admin-only route.
- Vendor payment history and downloadable receipts include submission status
  and the related bill.

Reports
~~~~~~~
- The report page provides Weeks, Months, and Yearly timeframe controls for its
  collection graph and totals.
- Date and activity filters update the displayed report data in the browser.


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
- The collector page shows the payment QR published in Payment Methods.
- Existing README.md was not modified. This file is the separate system guide.
