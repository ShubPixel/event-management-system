# Deployment guide

This repository contains the Event Management System application files only.
It is **not connected to any hosted instance, shared database, domain, or
account**. Every installation runs on infrastructure chosen by the person or
organisation deploying it, with its own database and environment secrets. No
data you enter is sent to the project author's environment.

The application is a standard PHP 8.1+ / MySQL-compatible web app. You can host
it on a traditional Apache or Nginx server, a container platform, or any
provider that runs the included `Dockerfile`.

```text
Browser ──HTTPS──► Your web server / container (PHP 8.1+, Apache or Nginx)
                             │
                             └──PDO MySQL──► Your MySQL-compatible database
                                                (self-hosted or managed)
```

The database model is documented in [docs/DATABASE.md](docs/DATABASE.md). All
schema files are in the repository root and `deploy/`.

## 1. Requirements

**Web application**

- PHP 8.1 or newer (the included image uses PHP 8.2) with:
  - `pdo_mysql`, `mbstring` (required)
  - `fileinfo` for upload validation
  - `openssl` for HTTPS calls to Google and email providers
  - a PHP build with `curl` or `allow_url_fopen` enabled (used for optional
    Google sign-in and HTTPS email delivery)
- Composer 2 (only to install dependencies; the Docker build does this for you)
- Apache 2 with `mod_rewrite` and `AllowOverride All` (the repository uses
  `.htaccess`), **or** Nginx with an equivalent deny configuration (see below)
- A writable `uploads/` is not required for new images (they are stored in the
  database), but legacy files under `uploads/events/` must remain readable if
  you use them.

**Database**

- A MySQL-compatible database that supports:
  - InnoDB transactions and foreign keys with `ON DELETE CASCADE`, `SET NULL`
    and `RESTRICT`
  - `utf8mb4` character sets, `ENUM`, `MEDIUMBLOB`, `TIMESTAMP` defaults and
    `CHECK` constraints
  - `GET_LOCK()` for the optional email outbox worker
- MySQL 8.0+ or MariaDB 10.3+ are the reference targets. Managed
  MySQL-compatible services work where those features are supported.
- You choose where the database lives: a local server, your own VPS, or any
  managed provider. Keep it reachable from the web host over the network or a
  private link.

**Optional integrations** (all disabled by default)

- An SMTP provider for registration confirmation emails
- An HTTPS email provider supported by the app (currently Brevo) for password
  reset codes
- A Google OAuth web client for Google sign-in

## 2. Create and initialise your database

Use your database provider's console or a MySQL client to create a database and
a dedicated application user. Example:

```sql
CREATE DATABASE event_management
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ems_user'@'%' IDENTIFIED BY 'replace-with-a-strong-password';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
  ON event_management.* TO 'ems_user'@'%';
```

The container and cover image handler run `CREATE TABLE IF NOT EXISTS`.
Keep `CREATE` and `REFERENCES` available for those checks. With an up-to-date
schema you can withhold `ALTER` and `INDEX` from the application account and
run future migrations separately.

Choose one of the SQL files:

| File | Use |
|---|---|
| `deploy/database.production.sql` | **Recommended for a new deployment.** Creates the full schema and one administrator, with no demo events. Import into an empty database. |
| `database.sql` | Local demonstration. Creates the `event_management` database, schema, a demo administrator, and three sample events. Do not use on a public site without replacing the samples. |
| `upgrade.sql` | Upgrades a database created by an older version of this project. Back up first. |
| `deploy/bans.sql`, `deploy/homepage.sql`, `deploy/photos.sql`, `deploy/login-limits.sql` | Idempotent table-creation files run by `docker/entrypoint.sh` on startup. On existing non-container installations, apply `deploy/login-limits.sql` before enabling password sign-in with this version. |

Import the production schema:

```bash
mysql --host "<your-db-host>" --port "<your-db-port>" \
  --user "<your-db-user>" --password \
  "<your-db-name>" < deploy/database.production.sql
```

> The schema file does not contain a `CREATE DATABASE` or `USE` statement, so
> the database name is whatever you pass on the command line / select in your
> provider's console. Set `DB_NAME` to match.

### Initial administrator

`deploy/database.production.sql` inserts one administrator:

- Roll number: `ADMIN001`
- Password: `Admin@123` (the same demo password used in local samples)

Sign in at `/admin-login.php` and **change the roll number, email, college and
password immediately**, before exposing the site. Alternatively, replace the
bcrypt hash in the SQL file before importing:

```bash
php -r "echo password_hash('your-strong-password', PASSWORD_DEFAULT), PHP_EOL;"
```

`bin/reset_admin.sql` is an optional local recovery helper; never use it to
"reset" a live administrator to the sample password without changing it right
away. See [docs/DATABASE.md](docs/DATABASE.md) for the seed and schema details.

### TLS connections

If your database provider requires TLS with a private CA, set `DB_SSL_CA` to
the CA bundle path readable by PHP (the Docker image already contains the
public bundle at `/etc/ssl/certs/ca-certificates.crt`). `config.php` enables
`PDO::MYSQL_ATTR_SSL_CA` and certificate verification when `DB_SSL_CA` is set.
Client-certificate (mTLS) or IAM-token authentication is not implemented;
adapt `config.php` if your provider requires it.

## 3. Configure environment variables

Copy `.env.example` to `.env` for local use, or set real server environment
variables on your hosting platform. Server environment variables take
precedence over `.env`. Never commit `.env` or real credentials — `.gitignore`
already excludes `.env`, `.env.*` (except `.env.example`), `.deploy/`, `vendor/`
and upload logs.

| Variable | Purpose | Default |
|---|---|---|
| `APP_URL` | Public origin used for generated links, cookies and OAuth redirects, e.g. `https://events.example.edu` (no trailing slash needed). Set it in production. | Auto-detects base path from the request; if unset and `RENDER_EXTERNAL_URL` is present, that platform value is used. |
| `APP_TIMEZONE` | PHP timezone for event times and reports. | `Asia/Kolkata` |
| `DB_HOST` | Database hostname or IP address. | `127.0.0.1` |
| `DB_PORT` | Database port. Use the port your provider assigns (commonly `3306`, `4000`, `25060`, …). | `3306` |
| `DB_NAME` | Database name. | `event_management` |
| `DB_USER` | Database user. Use a dedicated user, not `root`. | `root` |
| `DB_PASS` | Database password. | empty |
| `DB_SSL_CA` | Optional path to a CA certificate bundle for verified TLS. | empty |
| `MAIL_ENABLED` | Set to `1` to process registration confirmations through `bin/send-mail.php`. | `0` |
| `MAIL_FROM` | Sender address. For SMTP and HTTPS email providers this must be a verified sender. | empty |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE` | SMTP server for the outbox worker (`SMTP_SECURE` is `tls` or `ssl`). | empty / `587` / empty / empty / `tls` |
| `BREVO_API_KEY` | Optional Brevo HTTPS API key used to deliver password reset codes. | empty |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Optional Google OAuth web client. Requires `APP_URL`; register `<APP_URL>/google.php` as the redirect URI. | empty |

`config.php` reads a simple literal `KEY=value` `.env` file (no shell
expansion) and never executes it. Ensure `.env` is readable by the PHP process
and not served by the web server.

## 4. Install dependencies

```bash
composer install --no-dev --optimize-autoloader
```

The bundled Dockerfile runs this during the image build. `vendor/` is ignored
by Git and denied by `.htaccess`.

## 5. Host the application

### Option A — any PHP-capable server (Apache or Nginx)

1. Upload or clone the repository outside the web root if possible, or set the
   document root to the repository root (the entry points are in the root:
   `index.php`, `login.php`, `admin/`, `assets/`, etc.).
2. Ensure the web server serves `.php` through PHP 8.1+ and **enables the
   `.htaccess` rules** on Apache (`AllowOverride All` for the project
   directory). The `.htaccess` denies direct access to `.env`, `config.php`,
   `*.sql`, `*.md`, `composer.*`, `Dockerfile`, `render.yaml`, `deploy/`,
   `docker/`, `includes/`, `vendor/`, `.git`, `.deploy`, and PHP execution in
   `uploads/`.
3. On Nginx, `.htaccess` is ignored, so mirror those denies. Minimal example
   (adjust the PHP-FPM socket and paths):

   ```nginx
   server {
       listen 443 ssl;
       server_name events.example.edu;
       root /var/www/event-management-system;
       index index.php;

       # Adjust the certificate paths for your own certificate.
       ssl_certificate     /etc/letsencrypt/live/events.example.edu/fullchain.pem;
       ssl_certificate_key /etc/letsencrypt/live/events.example.edu/privkey.pem;

       location ~ /\.            { deny all; }
       location = /config.php    { deny all; }
       location = /Dockerfile    { deny all; }
       location = /render.yaml   { deny all; }
       location ~* \.(?:md|sql|log)$ { deny all; }
       location ~* ^/composer\.(?:json|lock)$ { deny all; }
       location ^~ /deploy/      { deny all; }
       location ^~ /docker/      { deny all; }
       location ^~ /docs/        { deny all; }
       location ^~ /includes/    { deny all; }
       location ^~ /bin/         { deny all; }
       location ^~ /vendor/      { deny all; }
       location ^~ /uploads/ {
           location ~* \.(?:php|phtml|phar)$ { deny all; }
       }

       location / {
           try_files $uri $uri/ =404;
       }

       location ~ \.php$ {
           include fastcgi_params;
           fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
           fastcgi_pass unix:/run/php/php8.2-fpm.sock;
       }
   }
   ```

4. Serve over HTTPS and redirect HTTP to HTTPS. With HTTPS, the session cookie
   is marked `Secure`; set `APP_URL` to the HTTPS origin.
5. Keep `display_errors` off in production (`docker/php.ini` shows the
   recommended values) and log PHP errors outside the public directory.
6. Use `php bin/send-mail.php` from cron if you enable SMTP confirmations (see
   below). It must run as the same user that can read `.env`/environment
   variables.

### Option B — Docker (any container platform or local Docker)

The included `Dockerfile` builds PHP 8.2 + Apache, installs Composer
dependencies, enables `mod_rewrite`/headers and copies `docker/php.ini`.

```bash
docker build -t event-management-system .

docker run -d --name ems -p 8080:80 \
  -e APP_URL="http://localhost:8080" \
  -e DB_HOST="host.docker.internal" \
  -e DB_PORT="3306" \
  -e DB_NAME="event_management" \
  -e DB_USER="ems_user" \
  -e DB_PASS="replace-with-your-password" \
  event-management-system
```

- The container listens on `$PORT` if your platform injects one, otherwise
  `80`. Map/publish the port your platform expects.
- On startup (`docker/entrypoint.sh`), when `DB_HOST` is set, the container
  runs the idempotent `deploy/bans.sql`, `bin/upgrade-roles.php` and
  `bin/upgrade-homepage.php` migrations. Ensure the database is reachable
  before starting the container.
- Database credentials and other secrets belong in your platform's secret /
  environment settings, never in the image or repository.
- New cover images and avatars are stored in the database, so they survive
  container restarts and redeploys. `uploads/events/` is only used for legacy
  files still referenced by old rows.

### Option C — Render (optional starter blueprint)

`render.yaml` is a convenience blueprint if you choose Render; it contains no
credentials or shared service URLs. It marks `DB_HOST`, `DB_PORT`, `DB_USER`,
`DB_PASS` and `DB_SSL_CA` as `sync: false`, so Render asks you for **your own**
database values when you create the Blueprint. You can also set them in the
service's Environment tab and redeploy.

Set `APP_URL` explicitly if you use a custom domain. If you use another
platform, ignore `render.yaml` — it is not required.

## 6. Optional integrations

**Password reset codes (HTTPS email)**

1. Create an account with the supported HTTPS email provider and verify a
   sender address.
2. Set `MAIL_FROM` to that verified sender and `BREVO_API_KEY` to your API key
   in the server environment.
3. HTTPS recovery works independently of `MAIL_ENABLED` and needs no worker.
   Without a configured sender, recovery tells users it is unavailable; codes
   are never displayed.

**SMTP registration confirmations**

1. Set `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`,
   `MAIL_FROM` and `MAIL_ENABLED=1`.
2. Schedule the outbox worker (every minute is typical):

   ```cron
   * * * * * cd /var/www/event-management-system && php bin/send-mail.php >> /var/log/ems-mail.log 2>&1
   ```

   The worker uses `GET_LOCK()` so only one instance processes the queue, and
   it exits quietly when `MAIL_ENABLED` is not `1`.

**Google sign-in**

1. In Google Cloud Console create an OAuth **Web application** client.
2. Add `<APP_URL>/google.php` as an authorised redirect URI.
3. Set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`; `APP_URL` must also be
   set because the redirect URI and OAuth state are built from it.
4. Test with an existing account whose email matches the Google account.
   Publish the consent screen for public use, or add test users while the app
   is in testing mode.

## 7. Verify your deployment

Replace `<your-origin>` with your own site URL:

- `<your-origin>/` and `<your-origin>/events.php` return `200`.
- `<your-origin>/admin-login.php` loads; signing in as `ADMIN001` /
  `Admin@123` works only until you change it.
- `<your-origin>/config.php`, `<your-origin>/.env`,
  `<your-origin>/deploy/database.production.sql`,
  `<your-origin>/includes/bootstrap.php`, `<your-origin>/vendor/autoload.php`
  and `<your-origin>/admin/` return `403` (Apache) or `403`/`404` (Nginx).
- A request to unknown `.php` files or direct `uploads/events/*.php` must not
  execute PHP.
- If Google sign-in is enabled, `<your-origin>/google.php` redirects to
  Google's sign-in screen and back to your origin.

## 8. Updating

- Update your checkout (or container image) and reinstall dependencies if
  `composer.lock` changed.
- If `upgrade.sql` contains new migrations for your existing database, back up
  first and import it.
- Bump the `?v=` query strings in `includes/views.php` when CSS or JavaScript
  changes so browsers pick up the new files.
- Restart/redeploy your service. Ensure the database is backed up regularly,
  including the image blobs stored in `event_images` and `user_photos`.

## 9. Troubleshooting

| Symptom | What to check |
|---|---|
| `Database connection failed` | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`; the database server must accept connections from your web host. For TLS-only providers set `DB_SSL_CA` to a readable CA bundle. |
| Deploy fails or container exits at startup | The startup migrations need a reachable database; check credentials/network and the container logs. |
| `403` on every page | Apache `AllowOverride All` (or equivalent) is required for `.htaccess`; on Nginx mirror the deny rules above. |
| Blank page / `500` | Check PHP error logs (not the browser). `display_errors` is off in production by design. |
| Google sign-in unavailable | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and `APP_URL` must all be set; the redirect URI must match `<APP_URL>/google.php` exactly. |
| Password reset says unavailable | Configure `MAIL_FROM` plus either `BREVO_API_KEY` or `MAIL_ENABLED=1` with SMTP settings. |
| Uploaded image missing after redeploy | `event_images`/`user_photos` should persist in your database. Confirm the database is not being reset on each deploy and that `max_allowed_packet` is larger than the upload limit (5 MB covers, 2 MB avatars). |
| Email queue not sending | `MAIL_ENABLED=1`, SMTP variables set, worker cron running; errors are logged without credentials. |

## 10. Post-deployment checklist

- [ ] HTTPS enabled; HTTP redirects to HTTPS.
- [ ] `APP_URL` set to your public origin.
- [ ] Own database created; dedicated user with a strong unique password.
- [ ] `deploy/database.production.sql` imported (or demo data replaced).
- [ ] Initial administrator credentials changed immediately.
- [ ] `DB_*` and any API keys stored only in server environment/secrets.
- [ ] `.env`, SQL, docs, `includes/`, `bin/`, `vendor/` and `config.php` are
      not publicly readable.
- [ ] `display_errors` off; PHP error log kept outside web root.
- [ ] Database backups scheduled (including BLOB tables).
- [ ] Cron worker configured if SMTP confirmations are enabled.
