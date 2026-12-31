# Deploying HUB on a local server

This is the runbook for installing HUB on one office server and keeping it running. The general
install steps are in the README; this file adds what a production install needs and the order to
do it in.

## What runs where

| Part | Where | Notes |
|---|---|---|
| Web app (all staff screens) | Office network only | Never published to the internet. |
| `/api/v1` (tickets and backup results from customer H-Mate servers) | Published through a Cloudflare Tunnel | Only this path. See [Publishing the API](#publishing-the-api). |
| Scheduler | Same server, every minute | Without it, reminders, webhook retries, the backup report and the end of live-access windows do not happen. |
| Database | MySQL 8 | The automated tests run on SQLite in memory; the office install uses MySQL 8. SQLite is fine for a trial only. |
| Mail | Any SMTP account | Reminders, new tickets, backup report and live-access requests are sent by email. |

Outbound HTTPS from the server must be allowed: replies and status changes are sent to each
customer's H-Mate webhook URL.

## 1. Server requirements

- PHP 8.2 or newer (8.3 is what the tests run on) with the extensions Laravel needs (`ctype`,
  `curl`, `dom`, `fileinfo`, `filter`, `mbstring`, `openssl`, `pdo`, `tokenizer`, `xml`) plus
  `pdo_mysql`.
- Composer.
- Node.js 20+ and npm, only to build the front-end assets.
- MySQL 8 with an empty database and a user that owns it.
- A web server with PHP-FPM (Nginx or Apache; IIS on Windows) whose document root is the
  `public/` folder. Not `php artisan serve`.

## 2. First install

1. Put the code on the server (for example `git clone`, then check out the release tag or branch).
2. Install dependencies and build:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```
3. Create `.env` from `.env.example` and fill in the [checklist](#3-env-checklist).
4. Generate the key once: `php artisan key:generate`. **Never run this again on this install**
   (see [Keys and secrets](#keys-and-secrets)).
5. Create the tables: `php artisan migrate --force`.
6. Cache the configuration:
   ```bash
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
7. Make `storage/` and `bootstrap/cache/` writable by the web server user.
8. Add the [scheduler](#4-scheduler).
9. Create the first admin:
   ```bash
   php artisan user:create "Full Name" name@example.com --role=admin
   ```
   It asks for the password without showing it. Create the other staff accounts from the Users
   page or with the same command and their role.
10. Sign in, open **Settings**, and set the reminder address, reminder days, ticket and backup
    report addresses, and the currency.
11. Run the [checks after deploy](#7-checks-after-deploy).

### Moving data from the old dashboard

If this database already holds the old subscription dashboard, take a full backup first. The first
`migrate` copies the old subscription columns into `client_product_subscriptions`, and gives every
existing payment the `DEFAULT_CURRENCY` from `.env` (the old dashboard has no contracts whose
currency they could take). Compare the number of clients and
subscriptions on the dashboard before and after.

The old dashboard ran on UTC, and MySQL converted its `TIMESTAMP` values (`created_at`,
`updated_at`, `changed_at`) with that server's own zone. Before moving data, run
`SELECT @@global.time_zone, @@system_time_zone;` on the old server. UTC (or `+00:00`): with
`DB_TIMEZONE=+03:00` the old times show correctly. A UTC+3 zone: the old times show 3 hours early
with any `DB_TIMEZONE`, and `+03:00` is still the right setting for new data. Dates (subscription
ends, payment dates) are `DATE` columns and are not affected.

## 3. `.env` checklist

| Key | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | The internal address staff use, e.g. `https://hub.office.lan` |
| `APP_TIMEZONE` | `Asia/Amman` (Qatar is the same offset, UTC+3 all year): a zone name, never an offset such as `+03:00`; HUB stops with an error on anything else. Times on the screens and in emails, "today" for overdue, expiry and reminders, and `REMINDER_SEND_AT` are in this zone; without it the app runs on UTC. Set it before the first `migrate`/`db:seed` and do not change it after go-live: stored times are not converted, so they would show hours off. |
| `LOG_LEVEL` | `error` (or `warning`) |
| `SESSION_ENCRYPT` | `true`, so a copy of the session store (files under `storage/framework/sessions` with `SESSION_DRIVER=file`, the sessions table with `database`) does not carry readable session data. |
| `CACHE_STORE` | `file` (as in `.env.example`) or `database`, never `array`. Webhook sends take a lock in the cache so the scheduler and a "Retry now" click never send the same delivery twice; that only works if both use the same store, which is why the scheduler runs as the web server user. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The MySQL database |
| `DB_TIMEZONE` | `+03:00`, the offset of `APP_TIMEZONE`: an offset such as `+03:00`, not a name (MySQL rejects `Asia/Amman` unless its time zone tables are loaded). MySQL converts `TIMESTAMP` columns with the connection's zone; without this it uses the MySQL server's zone, so changing that zone, or restoring a backup on a server with another zone, would show every stored time hours off. Set it before the first `migrate` and do not change it after go-live. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | The SMTP account. The default `log` mailer sends nothing. |
| `APP_NAME` | `"JCT HUB"`. `.env.example` has `Laravel`, and every email's header and signature, the page titles and `MAIL_FROM_NAME` (which defaults to `${APP_NAME}`) use it. |
| `REMINDER_SEND_AT` | Time of the daily reminders, backup report and overdue payments list, e.g. `08:00` |
| `TICKETS_API_PER_MINUTE` | API requests per installation per minute (default 120) |
| `TICKETS_API_URL` | The public address of the API, the tunnel hostname, e.g. `https://hub-api.example.com`. Links to files on staff replies sent to H-Mate start with it. Without it they start with `APP_URL`, which customer servers cannot open. |
| `BACKUP_GRACE_HOURS` | Hours after a backup is due before it counts as out of date (default 12) |
| `DEFAULT_CURRENCY` | The currency code, e.g. `USD`. Set it before the first `migrate`: payments that already exist and have no contract are given this currency (see [Moving data](#moving-data-from-the-old-dashboard)). It is also the currency until one is saved on the Settings page. |
| `TICKETS_WEBHOOK_ALLOW_PRIVATE` | Leave unset (`false`). `true` lets webhooks go to localhost and private addresses, for testing against an H-Mate on your own machine only. |

Reminder recipients and days, customer emailing, ticket, backup and overdue-payment addresses and
the currency can be set in `.env` (`REMINDER_*`, `TICKETS_NOTIFY`, `BACKUPS_NOTIFY`,
`OVERDUE_NOTIFY`, `DEFAULT_CURRENCY`), but the Settings page overrides them once saved, so set them
there. Set `DEFAULT_CURRENCY` in `.env` as well, before the first `migrate`, for the reason above.

## 4. Scheduler

Linux (crontab of the web server user):

```bash
* * * * * cd /path/to/hub && php artisan schedule:run >> /dev/null 2>&1
```

Windows: a Task Scheduler task that runs `php artisan schedule:run` in the HUB folder every minute.

What it runs (check with `php artisan schedule:list`):

| Command | When | What it does |
|---|---|---|
| `reminders:send` | Daily at `REMINDER_SEND_AT` | Subscription-ending reminders |
| `backups:report` | Daily at `REMINDER_SEND_AT` | Emails the backups that need attention |
| `payments:overdue` | Daily at `REMINDER_SEND_AT` | Emails the contract instalments past their due date (staff only, never the client) |
| `webhooks:retry` | Every minute | Retries replies/status changes H-Mate did not accept |
| `access:expire` | Every minute | Ends live-access windows on time |

## 5. Publishing the API

Customer H-Mate servers must reach `/api/v1` over HTTPS. Publish only that path through a
Cloudflare Tunnel (`cloudflared`) on the HUB server, so the staff screens stay internal and no
port is opened on the office router.

Example `config.yml` for `cloudflared`:

```yaml
tunnel: <tunnel-id>
credentials-file: /etc/cloudflared/<tunnel-id>.json
ingress:
  - hostname: hub-api.example.com
    path: ^/api/v1/
    service: http://localhost:80
  - service: http_status:404
```

The last rule answers 404 for everything else, including the login page. Check it from outside the
office:

- `https://hub-api.example.com/login` returns 404.
- `curl -i -X POST https://hub-api.example.com/api/v1/tickets` returns 401 (`Invalid or missing API key.`).

`cloudflared` passes the public hostname to the web server as the `Host` header. The web server
must serve HUB for that hostname on port 80 (for example as the default site, or with the hostname
in `server_name`) and must not redirect it to HTTPS: the tunnel already serves HTTPS.

Set `TICKETS_API_URL` to the same public address, scheme and host only (`https://hub-api.example.com`,
not `.../api/v1`; see the [checklist](#3-env-checklist)).

Give the H-Mate side the API address and the guide in `docs/hmate-ticket-api.md`. Each
installation's key and webhook secret come from its page in HUB.

## 6. Backups of HUB itself

Back up, daily, to a different machine:

- the MySQL database (`mysqldump --single-transaction hub > hub-YYYYMMDD.sql`);
- `storage/app/private/` (attachments and invoice scans);
- `.env`, kept separately from the database backups because it holds `APP_KEY`.

Test a restore on another machine before go-live, and again after major upgrades.

### Keys and secrets

`APP_KEY` encrypts the credential vault, installations' webhook secrets and saved database
passwords. Without the same key, a restored database is readable but those secrets are not. To
change the key, move the old one into `APP_PREVIOUS_KEYS` first, then set the new one.

## 7. Checks after deploy

1. `/up` returns 200.
2. Sign in as the admin; the dashboard and Settings open.
3. `php artisan schedule:list` lists the five commands, and the cron entry (or Windows task) for
   `schedule:run` exists for the web server user.
4. `php artisan reminders:send --dry-run` lists what would be sent and to whom.
5. Send a test email (for example, a live-access request) and confirm it arrives.
6. Outside the office: the two API checks in [Publishing the API](#publishing-the-api).
7. Create a test installation, post a ticket with its key as in `docs/hmate-ticket-api.md`, and
   reply to it with a file attached. Read the ticket back through the API and open the file's
   `url` from outside the office: it must start with `TICKETS_API_URL` and download the file. Then
   retire the installation.

## 8. Upgrading

```bash
php artisan down
git pull                      # or check out the new release
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

Take a database backup before `migrate`. Also before `migrate`, compare `.env` with the new
`.env.example` and add any new keys (for example `TICKETS_API_URL`): a migration can read a key
(`DEFAULT_CURRENCY` does), and a key left out falls back to its default, which for
`TICKETS_API_URL` is the internal `APP_URL`. Then run the checks above.

### Rolling back

Put the previous release's code back and restore the database backup taken before the upgrade.
`php artisan migrate:rollback` is only safe if nobody has used the new version yet: rolling back a
migration drops its tables or columns and the data in them.

Rolling back every migration (`migrate:reset`) does not work on this code base: the rollback of
`2026_03_23_055439` drops `branches.link`, a column that migration skipped adding when it already
existed, so the reset then fails at `2025_08_03_061746`. That is one more reason to roll back by
restoring the backup.

The first upgrade from the old dashboard moves every subscription into one table. Its rollback
removes the moved rows, and with them every renewal and price change made since, because the old
columns are no longer written. To go back from that release, restore the backup.
