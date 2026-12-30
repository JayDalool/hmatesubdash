# hmatesubdash

## Subscription Portal

This Laravel Subscription Portal is used to manage:

- Clients
- Products
- Product Licenses (with a Needs renewal view for expiring and expired licenses)
- Branches
- Contacts
- Payments
- Subscription History
- Activity Logs
- Database Credentials

The system is intended for internal company use and gives staff a central place to track client subscriptions, license expiry, branch records, contact details, and payment history.

## Current Stack

- Laravel 12
- PHP 8.2 or higher
- Blade / Tailwind UI
- SQLite by default
- MySQL or MariaDB supported for shared multi-user deployments

## Main Features

- Secure login and authenticated dashboard access
- Client creation, editing, viewing, and deletion
- Product management with active/inactive status
- Product license management with expiry tracking
- Licenses list with a Needs renewal view for expiring and expired licenses
- Branch, contact, and payment management per client
- Subscription and price history tracking
- Activity logging for license changes
- Client and branch database credential storage

## Requirements

Before setup, make sure the deployment machine has:

- PHP 8.2+
- Composer
- Node.js and npm
- A writable `storage` directory
- A writable `bootstrap/cache` directory

Recommended for internal production use:

- Use a proper local web server such as Apache, Nginx, or IIS
- Keep the app on the company network only
- Set `APP_ENV=production`
- Set `APP_DEBUG=false`

Do not use `php artisan serve` as the production web server.

## Database Options

### Option 1: SQLite

SQLite is the default setup in `.env.example` and is fine for:

- single-machine use
- light internal usage
- simple deployments

Set in `.env`:

```env
DB_CONNECTION=sqlite
DB_DATABASE=database/database.sqlite
```

Then create the file if it does not exist:

```bash
type nul > database\database.sqlite
```

### Option 2: MySQL or MariaDB

Use MySQL or MariaDB if:

- multiple staff will use the portal at the same time
- the app will be hosted on an internal shared server
- you want easier centralized backup/maintenance

Example `.env` values:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hmatesubdash
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

## Installation

From the project root:

```bash
composer install
npm install
```

Copy the environment file:

```bash
copy .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

Only generate the key on a new install. Saved customer database passwords are encrypted with `APP_KEY`, so replacing it on an existing install makes them unreadable. To rotate the key, put the old one in `APP_PREVIOUS_KEYS`.

Configure the database in `.env`, then run migrations:

```bash
php artisan migrate
```

Build frontend assets:

```bash
npm run build
```

If the app stores logos or public files, create the storage link:

```bash
php artisan storage:link
```

## Create a User and Sign In

The portal uses Laravel authentication. All main routes are protected and require login.

### Recommended first-user method

Public sign-up is disabled. Create each staff account on the server:

```bash
php artisan user:create "Full Name" name@example.com
```

The command asks for the password without showing it. Then sign in from:

```text
/login
```

### Optional seeded test user

If you run seeders in a non-production environment, the current seeders may create test users such as:

- `test@example.com`
- password: `password`

Do not rely on seeded test credentials in production. Create a real internal user and change/remove any test users before go-live.

## Running Locally for Testing

For local development or testing only:

```bash
php artisan serve
```

Then open:

```text
http://127.0.0.1:8000
```

## Production / Internal Deployment Checklist

The full runbook for an office server (scheduler, mail, publishing the API, backups, upgrades,
checks after deploy) is in [docs/deployment.md](docs/deployment.md).

Use these commands for a production-style deployment:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Recommended final `.env` settings:

```env
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=error
```

Also verify:

- the app is reachable only on the internal network
- file permissions are correct
- the database is backed up regularly
- `storage/logs` is writable
- `public/.env` does not exist

### Renewal reminders

`php artisan reminders:send` emails a reminder for each subscription that ends in one of the
reminder days (each reminder once). The recipients and the days are set on the **Settings** page
(admin). By default reminders go only to the addresses set there; "Also email the customer's
contacts" sends them to the customer as well, with the Settings addresses copied. The command runs
daily from the scheduler, which needs this cron entry on the server:

```cron
* * * * * cd /path/to/hmatesubdash && php artisan schedule:run >> /dev/null 2>&1
```

Set real mail settings in `.env` (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
`MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`); the default `log` mailer only writes emails to the log.
`REMINDER_RECIPIENTS`, `REMINDER_DAYS_BEFORE_END` and `REMINDER_EMAIL_CUSTOMERS` are only the
starting values until the Settings page is saved. `REMINDER_SEND_AT=08:00` sets the time. Check
what would be sent with `php artisan reminders:send --dry-run`.

### Quotations, contracts and payments

- Quotations and Contracts are in the sidebar for roles with `commercial.view` (admin, staff).
  Accepting a quotation creates the contract, one instalment for its value, and a subscription
  per quoted line.
- Payments are recorded against a contract and fill its instalments oldest first, so partial
  payments and overpayments need no manual matching. Balances and overdue amounts follow.
- `payments:overdue` runs daily and emails the instalments past their due date on draft and
  active contracts (the dashboard's overdue figure) to "Daily list of overdue payments" on the
  Settings page (starting value `OVERDUE_NOTIFY`). Clients are not emailed.
- HUB records invoice numbers from the accounting system; it does not issue invoices. A scan of
  the invoice can be attached to the payment (PDF, JPG or PNG), when it is recorded or later from
  the contract page.
- One currency, set on the Settings page (starting value `DEFAULT_CURRENCY`). New quotations and
  contracts take it; existing ones keep the currency they were made in.
- Attachments are stored on the `local` disk (`storage/app/private`), not in `public/`, and are
  downloaded through the app with permission checks. Include that folder in backups.

### Support tickets from H-Mate

- Each customer H-Mate is added under **Installations**; HUB issues it an API key and a webhook
  secret. H-Mate posts tickets and customer replies to `/api/v1/tickets`; staff replies and
  status changes go back to H-Mate as signed webhooks. The full contract for the H-Mate side is in
  [docs/hmate-ticket-api.md](docs/hmate-ticket-api.md).
- The API must be reachable from customer sites over HTTPS, and HUB must reach each customer's
  tunnel address. HUB is planned to run on a local server: publish it with a Cloudflare Tunnel
  (as the customer servers already are) so customer sites can reach `https://<hub host>/api/v1`
  without opening ports. Only `/api/v1/*` needs to be public; the staff screens can stay on the
  local network or behind Cloudflare Access.
- Set `TICKETS_API_URL` to that public address (for example `https://hub-api.example.com`).
  Attachment links sent to H-Mate start with it; without it they use `APP_URL`, which customer
  sites cannot open when staff use HUB at an internal address.
- Webhook URLs must point to a public address: HUB refuses hosts that are, or resolve to,
  localhost, private or reserved addresses, and does not follow redirects. To test against an
  H-Mate on your own machine or LAN, set `TICKETS_WEBHOOK_ALLOW_PRIVATE=true` locally; never in
  production.
- The scheduler (same cron line as reminders) retries failed webhooks every minute.
- `TICKETS_NOTIFY=support@example.com` emails new tickets to the support inbox. Response and
  resolution targets per priority are in `config/tickets.php`.
- Roles: `support` works tickets; `technical` also manages installations.

### Dashboard, search, timeline and reports

- The **dashboard** adds an Overview: subscriptions by status and by product/plan, renewals in the
  next 30 days (filter to one product), and, per role, contract balances and overdue amounts,
  payments this month, ticket workload, backups needing attention, the sales pipeline and live
  access waiting for approval. Each block is built only for roles that may see that area.
- **Search** (box at the top of the sidebar) covers clients, branches, contacts, quotations,
  contracts, payments (transaction or invoice ref.), tickets, installations, backups, leads and
  live-access requests, limited by role. Credentials are never searched.
- **Timeline** (button on the client page) lists subscription changes, notes, reminders,
  quotations, contracts, payments, tickets, backup problems, live access and the original lead,
  newest first, limited by role.
- **Reports** (`/reports`): subscriptions, renewals, payments, contract balances, tickets (with
  response/resolution on time), backups, sales pipeline and the live-access log. Each opens on
  screen and downloads as CSV (UTF-8 for Excel, formula-safe). Each report needs the same
  permission as its screens; exports are logged. PDF export is not built.

### Live access to customer environments

- **Live Access** (`/access`): request → approval by a senior administrator (not the requester or
  technician, password required) → time-limited session → close with a work summary. Approvers
  can revoke at any time; `access:expire` ends windows every minute. Full audit trail per request.
- HUB records and approves; the Tailscale access itself is still granted by hand. Limits and
  options (automation, MFA, session recording) are in [docs/live-access.md](docs/live-access.md).

### Leads (CRM)

- **Leads** (`/leads`, roles with `leads.view`: admin, staff) records potential customers with
  contact details, interested product and plan, expected value, owner and next follow-up date.
- Stages are New, Contacted, Negotiation, Follow-up, Won and Lost (`config/leads.php`). Every
  follow-up and stage change is kept in the lead's history; Lost needs a reason.
- *Follow-up due* lists open leads whose follow-up date has arrived.
- **Convert to client** (Won leads) creates the client and its contact from the lead and opens a
  new quotation with the product and plan already filled in.

### Technical operations

- **Server profile** per installation (environment, hosting, OS, specs, versions, Tailscale and
  tunnel names). No passwords in it.
- **Credential vault** (`/vault`): passwords and keys are encrypted with `APP_KEY` and never shown
  in lists, exports or the client page. Revealing one needs `vault.reveal` and a password
  confirmation within the last `AUTH_PASSWORD_TIMEOUT` seconds; every reveal, change and delete is
  in the activity log with user and IP. Only the technical role (and admin) have vault access.
  Back up `APP_KEY` safely: without it the vault cannot be decrypted.
- **Backups** (`/backups`): each backup has a type, schedule and expected interval. Status comes
  from staff (Record a result) or from H-Mate (`POST /api/v1/backups`, same API key as tickets).
  A backup is *out of date* when its last success is older than the expected interval plus
  `BACKUP_GRACE_HOURS`. Follow-ups have an owner and a target date. `backups:report` runs daily
  and emails the list needing attention to `BACKUPS_NOTIFY`.

## Core Workflow Notes

After signing in, the main workflows are:

1. Create a client
2. Add branch, contact, and payment records as needed
3. Add products
4. Assign product licenses to clients
5. Check Licenses → Needs renewal for expiring and expired licenses
6. Review activity logs and subscription history
7. Save client or branch database credentials when required

## Troubleshooting

If configuration or cached views seem stale:

```bash
php artisan optimize:clear
php artisan config:clear
php artisan cache:clear
php artisan route:clear
php artisan view:clear
```

If migrations fail:

- verify the database connection
- verify the database user has permission to create/update tables
- check whether the target database already contains old tables from another install

If the app shows a server error after deployment:

- confirm PHP is version 8.2 or higher
- confirm Composer dependencies were installed
- confirm `.env` exists and is correct
- confirm `APP_KEY` was generated
- check `storage/logs/laravel.log`

## Security Recommendations

For internal production use:

- keep `APP_DEBUG=false`
- use strong passwords for all staff accounts
- remove or avoid seeded demo users
- do not expose database passwords in documentation or screenshots
- back up the database regularly
- back up `APP_KEY` separately from the database; saved database passwords cannot be recovered without it
- restrict server access to company staff only

## Notes

- SQLite is the easiest setup for one-machine or low-concurrency internal use.
- MySQL or MariaDB is the better long-term choice for a shared office deployment.
- The product license cards on the dashboard count license records, not client subscriptions. They only show non-zero values when product licenses have been created.
