# hmatesubdash

# Subscription Portal — User Guide

## Overview

The Subscription Portal is a centralized system designed to manage client subscriptions, product licenses, and related operational information in one place.

The goal of the system is simple:
to give administrators a clear, reliable view of which clients are using which products, when subscriptions start and end, and what changes have happened over time.

This system also keeps a full history of important actions, so nothing is lost and everything can be tracked when needed.

---

# Main Features

The portal currently supports the following core functionality:

* Create and manage clients
* Assign subscription plans
* Add and manage product licenses
* Track subscription start and end dates
* Automatically calculate license status (Active, Expiring, Expired, Suspended)
* Manage branches and contacts for each client
* Record payments
* Store database connection details
* Maintain a full activity log of license changes

Every major action is recorded, which helps with auditing, troubleshooting, and understanding the history of each client.

---

# How to Start the Application

Follow these steps to run the system locally.

## 1. Install dependencies

From the project root directory, run:

```bash
composer install
npm install
```

---

## 2. Configure the environment

Copy the example environment file:

```bash
cp .env.example .env
```

Then update the database settings inside `.env`:

```env
DB_DATABASE=your_database_name
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

---

## 3. Generate the application key

```bash
php artisan key:generate
```

---

## 4. Run database migrations

```bash
php artisan migrate
```

If seed data exists:

```bash
php artisan db:seed
```

---

## 5. Start the server

```bash
php artisan serve
```

Then open your browser and go to:

```text
http://127.0.0.1:8000
```

---

# How to Use the System

## Creating a Client

1. Click **Add Client**
2. Enter the client name and basic details
3. Select a subscription plan
4. Save

Once the client is created, you can manage everything related to that client from their profile page.

---

## Managing Product Licenses

To assign a product to a client:

1. Open the client record
2. Go to the **Product Licenses** tab
3. Click **Add License**
4. Select the product
5. Enter:

* License key
* Start date
* End date
* Price
* Notes (optional)

6. Save

The system will automatically calculate the license status.

---

## License Status Logic

The system determines the status based on the end date.

Active
The license is valid and not close to expiry.

Expiring
The license will expire within 90 days.

Expired
The end date has passed.

Suspended
The license was manually suspended.

---

## Editing a License

You can update any license information at any time.

Common updates include:

* Changing the price
* Extending the end date
* Updating notes
* Suspending a license

Every change is recorded automatically in the activity log.

---

## Activity Log

Each license keeps a history of changes.

Examples of logged actions:

* License created
* Price updated
* End date extended
* Notes changed
* Status updated
* License deleted

The log shows:

* What changed
* When it changed
* Who made the change

This helps maintain accountability and traceability.

---

## Managing Branches

Branches allow a client to have multiple locations or installations.

To add a branch:

1. Open the client
2. Go to the **Branches** tab
3. Click **Add Branch**
4. Enter:

* Branch name
* Location
* Subscription dates
* Price

5. Save

---

## Managing Contacts

Contacts represent people associated with a client.

You can:

* Add new contacts
* Edit contact details
* Store email and phone information
* Delete contacts if needed

---

## Recording Payments

Payments can be recorded to track subscription revenue.

Steps:

1. Open the client
2. Go to the **Payments** tab
3. Click **Add Payment**
4. Enter:

* Amount
* Date
* Payment method

The total payments will be automatically calculated.

---

## Database Credentials

The system allows storing database connection details for each client or branch.

This is useful for:

* Support access
* Deployment tracking
* Maintenance management

Fields include:

* Host
* Port
* Database name
* Username
* Password
* Subscription start date
* Subscription end date

---

# Troubleshooting

## If the system does not load

Run:

```bash
php artisan optimize:clear
```

Then restart the server.

---

## If migrations fail

Check:

* Database connection
* Database permissions
* Existing tables

Then run:

```bash
php artisan migrate:fresh
```

---

## If changes are not visible

Clear caches:

```bash
php artisan cache:clear
php artisan config:clear
php artisan view:clear
php artisan route:clear
```

---

# Current Scope of the System

This version focuses on:

* Client management
* Product license tracking
* Subscription monitoring
* Activity logging
* Operational visibility

Future enhancements may include:

* Notifications for expiring licenses
* Reporting dashboards
* License suspension and void workflows
* Role-based permissions
* Export and reporting tools

---

# Final Notes

The system is designed to be practical, predictable, and easy to maintain.

If something feels confusing, slow, or missing, it is worth reporting. Small usability feedback early saves a lot of time later.

This is a working system, and testing feedback is a critical part of finishing it properly.
