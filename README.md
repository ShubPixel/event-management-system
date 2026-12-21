# Event Management System

A PHP 8 + MySQL platform for running a college event programme end to end.
Students discover and register for events, carry a QR admission pass and leave
feedback afterwards. Organisers publish events, scan passes at the door and read
attendance reports from one admin console.

> **Self-contained source code:** this repository contains the application
> files only. It does not include a hosted site, a shared database, or any
> connection to another installation. You deploy your own copy on the host and
> database of your choice. See [DEPLOYMENT.md](DEPLOYMENT.md) for setup and
> [docs/DATABASE.md](docs/DATABASE.md) for the database model specification.

**Guides:** [Deployment](DEPLOYMENT.md) · [Database model](docs/DATABASE.md) · [Security](SECURITY.md)

![Event Management System home page](docs/screenshots/home.jpg)

## Screenshots

<p>
  <img src="docs/screenshots/events.jpg" alt="Events listing with search, filters and event cards" width="49%">
  <img src="docs/screenshots/reports.jpg" alt="Admin reports with attendance bars and export controls" width="49%">
</p>

## Features

**Public site**
- Cinematic landing page with live programme highlights and a bundled video intro
- Event listing with search, category filters and sorting
- Event detail pages with schedule, venue, capacity and seats left
- Account registration, sign-in and one-time-code password recovery
- Google sign-in for verified Google accounts (when configured)

**Attendees**
- Dashboard with registrations, interests and upcoming schedule
- Register for or cancel a seat, with capacity and duplicate checks
- Save interests for recommendations
- Unique QR admission pass with printable layout and manual pass code
- Entry opens two hours before the event; check-in is recorded against the pass
- Star rating and comment after the event is completed

**Organisers and administrators**
- Dashboard with live attendance and registration activity
- Create, edit, publish, complete or delete events, with optional cover images
- QR check-in by camera, uploaded image or manual code
- Manage registrations, accounts, roles and time-boxed account restrictions
- Feedback moderation with ratings and comments
- Reports with attendance percentages, ratings, CSV export and print/PDF view
- Curated homepage highlights and poster showcase import

## Tech stack

- **PHP 8.2** in the included container (requires 8.1+), with PDO prepared statements throughout
- **MySQL 8.0+ / MariaDB 10.3+** or any managed MySQL-compatible database you choose
- **Apache** with `mod_rewrite` and `.htaccess` rules (Nginx configuration is documented in the deployment guide)
- Composer packages: `chillerlan/php-qrcode` and `phpmailer/phpmailer`
- `html5-qrcode` for camera scanning, plus plain CSS and vanilla JavaScript — no build step
- **Docker** image included, optional; the app runs on any PHP 8.1+ host or container platform

## Requirements

- PHP 8.1 or newer with `pdo_mysql`, `mbstring`, `fileinfo` (and `openssl` for optional HTTPS integrations)
- MySQL 8.0+ / MariaDB 10.3+, or a MySQL-compatible managed service supporting the features in [docs/DATABASE.md](docs/DATABASE.md)
- Composer 2
- Apache with `mod_rewrite` and `AllowOverride All`, or an equivalent Nginx configuration

## Getting started

1. **Install dependencies**

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

2. **Create the database**

   Create your own MySQL-compatible database (any host or provider), then import
   the schema. `database.sql` creates the `event_management` database with all
   tables and demo data for local evaluation:

   ```bash
   mysql -u root -p < database.sql
   ```

   For a real deployment, import `deploy/database.production.sql` into an empty
   database instead — it creates the schema and one administrator with no demo
   events. To upgrade an older database, back it up and import `upgrade.sql`.

3. **Configure the environment**

   ```bash
   cp .env.example .env
   ```

   Edit `.env` — it is ignored by Git and must never be committed:

   ```dotenv
   APP_URL=http://127.0.0.1:8099
   APP_TIMEZONE=Asia/Kolkata
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=event_management
   DB_USER=ems_user
   DB_PASS=change-me
   MAIL_ENABLED=0
   ```

   Point `DB_*` at **your** database. Server environment variables take
   precedence over `.env` and are recommended for production.

4. **Run locally**

   ```bash
   php -S 127.0.0.1:8099 -t .
   ```

   Open <http://127.0.0.1:8099/>.

5. **Sign in**

   - Attendee: create an account at `register.php`, then sign in at `login.php`.
   - Administrator (local demo only): `admin-login.php` with roll number
     `ADMIN001` and password `Admin@123`.

   **Change the demo administrator's roll number, email and password immediately**
   after importing the sample database. The demo events and accounts are samples
   for local evaluation — replace or delete them before exposing a deployment.

## Database model

The complete data model is specified in [docs/DATABASE.md](docs/DATABASE.md):
entity-relationship diagram, all 12 tables with column types and defaults,
keys and indexes, foreign-key delete rules, portability requirements, seed
data, and import instructions. The executable schema lives in `database.sql`,
`deploy/database.production.sql` and `upgrade.sql`.

The application does not ship with any database credentials or hosted database.
Where the database runs — local, self-managed, or a managed MySQL-compatible
service — is entirely up to you.

## Configuration reference

| Variable | Purpose |
|---|---|
| `APP_URL` | Public origin used for links, cookies and redirects. When unset, the app derives its base path from the request (or uses a platform-provided origin variable if present). Set it explicitly in production. |
| `APP_TIMEZONE` | PHP timezone for schedules and reports (default `Asia/Kolkata`). |
| `DB_HOST`, `DB_PORT`, `DB_NAME` | Connection to your MySQL-compatible database. |
| `DB_USER`, `DB_PASS` | Database credentials. Use a dedicated database user, not `root`, in production. |
| `DB_SSL_CA` | Optional path to a CA bundle when your database requires verified TLS (for example a managed service). |
| `MAIL_ENABLED` | `1` enables SMTP confirmation emails through the outbox worker. |
| `MAIL_FROM` | From address. For HTTPS recovery this must be a verified sender. |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE` | Optional SMTP delivery for `bin/send-mail.php`. |
| `BREVO_API_KEY` | Optional Brevo HTTPS API key for password-reset codes. |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Optional Google OAuth web client. Register `APP_URL/google.php` as a redirect URI. |

## Email and password recovery

Login and recovery accept a roll number or email. Recovery sends a one-time code
directly to the registered address through the optional HTTPS email provider
(Brevo) or configured SMTP. Codes are never displayed and are not placed in the
mail outbox. Without a configured sender, recovery reports that it is
unavailable.

For optional SMTP registration confirmations:

1. Configure SMTP in the environment and set `MAIL_ENABLED=1`.
2. Run the outbox worker regularly:

   ```bash
   php bin/send-mail.php
   ```

   Example cron entry:

   ```cron
   * * * * * cd /var/www/event-management-system && php bin/send-mail.php >> /var/log/ems-mail.log 2>&1
   ```

Password reset codes are hashed at rest, expire after 10 minutes, allow limited
attempts and are rate limited per session.

## Deployment

This repository includes a `Dockerfile`, an optional `render.yaml` starter
blueprint and the production SQL file. Any PHP 8.1+ host or container platform
can run it with your own MySQL-compatible database — see
[DEPLOYMENT.md](DEPLOYMENT.md) for a step-by-step guide covering Docker,
Apache/Nginx, environment variables and optional integrations.

There is no default remote database, shared hosting account or hosted demo
linked from this project. Keep all secrets in your own hosting provider's
environment settings — never in the repository. `.env`, `.env.*` (except
`.env.example`), `.deploy/`, `vendor/` and runtime uploads are ignored by Git.

## Security notes

- All SQL uses PDO prepared statements.
- All output is escaped; CSRF tokens protect state-changing forms.
- Passwords use `password_hash()` / `password_verify()`. After ten failed attempts,
  password sign-in pauses for the rest of the account's five-minute window.
  Existing non-container installations must apply `deploy/login-limits.sql` before upgrading.
- Sessions regenerate on sign-in and use `HttpOnly` + `SameSite=Lax` cookies
  (and `Secure` when HTTPS is detected).
- Admin routes call `require_login('admin')`; super-admin actions add another check.
- Event images are MIME-verified, size-limited, randomly named and stored as blobs
  in `event_images`, then served by `event-image.php` so they survive restarts.
- `avatar.php` serves validated profile photos from `user_photos` only to the signed-in owner and administrators.
- Password reset codes are hashed, single-use, expiring and rate limited.
- `.htaccess` denies direct access to configuration, SQL, docs, `includes/`,
  `vendor/`, `bin/`, `deploy/`, `docker/` and script execution under `uploads/`.
- `display_errors` is off in the production image (`docker/php.ini`).

To report a vulnerability, follow [SECURITY.md](SECURITY.md) — please do not open
a public issue for security problems.

## Production checklist

- Serve over HTTPS and redirect HTTP to HTTPS.
- Set `APP_URL` to your public origin so links, cookies and redirects are correct
  behind proxies.
- Use your own database with a dedicated user limited to that database.
- Use a strong, unique administrator password and a real administrator email.
- Keep `display_errors` off and log errors outside the web root.
- Confirm `.env`, `config.php`, `*.sql`, `*.md`, `includes/`, `bin/`, `vendor/`,
  `deploy/`, `docker/` and `composer.*` are not served.
- Keep the `uploads/` script-execution rules in place.
- Schedule `php bin/send-mail.php` if email is enabled.
- Set up database backups (including the image BLOB tables).
- Remove or replace demo events and accounts before launch.

## Project structure

```text
event-management-system/
├── index.php                  Public landing page and live programme
├── events.php                 Event listing with search and filters
├── event-detail.php           Event detail, registration and pass entry
├── event-image.php            Serves cover images stored in the database
├── event-pass.php             Printable QR admission pass
├── feedback.php               Post-event rating form
├── login.php / register.php   Attendee authentication
├── admin-login.php            Administrator authentication
├── forgot-password.php        One-time-code password recovery
├── google.php                 Google OAuth callback
├── privacy.php                Privacy policy (provider-neutral template)
├── user-dashboard.php         Attendee overview
├── my-events.php              Registrations and interests
├── profile.php                Account details and password change
├── admin/                     Operations console (events, check-in, users, reports)
├── includes/                  Bootstrap, helpers, services and shared views
├── assets/css/theme.css       Design layer (loaded after legacy style.css)
├── assets/js/theme.js         Landing hero choreography
├── assets/js/app.js           Navigation, forms and scanning helpers
├── assets/hero.mp4            Bundled landing intro film (self-hosted)
├── Dockerfile                 PHP 8.2 + Apache production image
├── render.yaml                Optional Render starter blueprint (no credentials)
├── deploy/                    Production SQL (schema and first administrator)
├── uploads/events/            Legacy cover images (new images live in the database)
├── bin/send-mail.php          CLI email outbox worker
├── bin/showcase.php           Optional CLI showcase importer
├── database.sql               Fresh schema + demo data
├── upgrade.sql                Migration for an older schema
├── docs/DATABASE.md           Database model specification
├── docs/screenshots/          Screenshots used in this README
├── DEPLOYMENT.md              Host-agnostic deployment guide
├── SECURITY.md                Vulnerability reporting policy
└── .env.example               Environment template
```

Legacy URLs such as `event_details.php`, `add_event.php`, `edit_event.php`,
`delete_event.php`, `view_registrations.php`, `change_password.php` and
`register_event.php` redirect to their current equivalents.

## Landing hero timing

The landing film (`assets/hero.mp4`) controls when the page copy arrives. The
timings live at the top of `assets/js/theme.js`:

- `REVEAL_AT = 6.0` — seconds of video before the headline and copy begin to appear.
- `FAN_OPEN = 7.0` — seconds before the layout settles into its resting state.
- `HARD_FALLBACK = 12000` — milliseconds after which the page is revealed even if
  the video never fires `ended` or `error`.

If the video is blocked by the browser, a “Play intro” button appears and the page
still reveals itself. After changing CSS or JavaScript, bump the `?v=` cache
version in `includes/views.php`.

## License

Proprietary — all rights reserved. See [LICENSE](LICENSE).
