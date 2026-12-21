# Database model

This document specifies the database the Event Management System expects. It is
independent of any hosting provider: you choose where the database runs and who
operates it. The reference schema is written for MySQL-compatible engines
(MySQL 8.0+, MariaDB 10.3+, or a managed MySQL-compatible service that supports
the features listed under [Portability requirements](#portability-requirements)).

The executable reference files are:

| File | Purpose |
|---|---|
| `database.sql` | Complete schema plus a local demo administrator and sample events. |
| `deploy/database.production.sql` | Fresh production schema plus one administrator account, no demo events. |
| `upgrade.sql` | Migrates databases created by older versions to the current model. |
| `deploy/bans.sql`, `deploy/homepage.sql`, `deploy/photos.sql`, `deploy/login-limits.sql` | Idempotent `CREATE TABLE IF NOT EXISTS` files; run at container startup or manually. |
| `bin/reset_admin.sql` | Local demo recovery helper (resets the `ADMIN001` account to the sample password). Not for production. |

If this document and the SQL files ever disagree, the SQL files are the source
of truth. There are no stored procedures, triggers, views or scheduled database
events; all behaviour lives in the PHP application.

## Conventions

- **Engine / charset:** InnoDB tables, `utf8mb4` character set,
  `utf8mb4_unicode_ci` collation (the database is created that way in
  `database.sql`).
- **Primary keys:** `INT UNSIGNED AUTO_INCREMENT` unless noted. Foreign-key
  columns must use the same `INT UNSIGNED` type.
- **Date and time:** business times (`events.starts_at`, `events.ends_at`,
  `checked_in_at`, `expires_at`, `used_at`, `sent_at`) are `DATETIME` values
  interpreted in the PHP timezone (`APP_TIMEZONE`, default `Asia/Kolkata`).
  Audit columns `created_at` / `updated_at` are `TIMESTAMP` with automatic
  defaults. Account bans use Unix epoch seconds in `BIGINT`.
- **Credentials:** `users.password` stores a PHP `password_hash()` value (bcrypt
  by default, 255 characters), never plaintext. Passwords are 8–72 bytes.
- **Identifiers:** roll numbers are stored trimmed and upper-cased (`A–Z`,
  `0–9`, `.`, `/`, `_`, `-`; 1–50 characters, no spaces). Emails are trimmed and
  lower-cased. Both are unique.
- **Admission passes:** `pass_token` is 64 lowercase hex characters
  (32 random bytes); `pass_code` is 12 uppercase hex characters (6 random
  bytes); the QR payload is `EMS1:<pass_token>`. Both are unique and are issued
  lazily when a registration first needs a pass.
- **Binary media:** profile and event images are stored in `MEDIUMBLOB`
  columns. Uploads are validated as JPG/PNG/WebP by MIME/dimensions and capped
  in the application at 2 MB for avatars and 5 MB for event covers.
  `users.photo_path` stores `avatars/<32-hex-token>.<ext>`; `events.image_path`
  stores `uploads/events/<32-hex-token>.<ext>`. The token matches the BLOB row
  key. Legacy files on disk are used first if the path exists in
  `uploads/events/`.
- **No provider coupling:** nothing in the schema references a specific host,
  domain, account or vendor.

## Entity-relationship diagram

```mermaid
erDiagram
    USERS ||--o| USER_BANS : "has restriction"
    USERS ||--o| LOGIN_LIMITS : "has attempt counter"
    USERS ||--o{ PASSWORD_RESET_CODES : "requests"
    USERS ||--o| USER_PHOTOS : "uploads"
    USERS ||--o{ USER_INTERESTS : "selects"
    USERS ||--o{ EVENTS : "creates"
    USERS ||--o{ EVENT_REGISTRATIONS : "registers"
    USERS |o--o{ EVENT_REGISTRATIONS : "checks in"
    USERS ||--o{ FEEDBACK : "writes"
    EVENTS ||--o{ EVENT_REGISTRATIONS : "has"
    EVENTS ||--o{ FEEDBACK : "receives"
    EVENTS |o--o{ HOMEPAGE_HIGHLIGHTS : "highlighted by"
    EVENT_REGISTRATIONS |o--o{ EMAIL_OUTBOX : "queues"
```

`EVENT_IMAGES` is a standalone blob store: `events.image_path` refers to an
`event_images.id` by naming convention, not by a foreign key.

## Tables

### `users`

One row per account (attendees and administrators).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` | no | auto-increment | Primary key. |
| `name` | `VARCHAR(100)` | no | | Display / attendee name (2–100 characters in app). |
| `roll_number` | `VARCHAR(50)` | no | | Login identifier; unique via `uq_users_roll_number`. |
| `college` | `VARCHAR(190)` | no | | College / organisation. |
| `email` | `VARCHAR(190)` | no | | Login identifier; `UNIQUE`. |
| `phone` | `VARCHAR(30)` | yes | `NULL` | Optional contact number. |
| `password` | `VARCHAR(255)` | no | | `password_hash()` output. |
| `role` | `ENUM('admin','user')` | no | `'user'` | Base role. Admin routes require `admin`; public registration always creates `user`. |
| `is_super_admin` | `TINYINT(1)` | no | `0` | When `1` on an `admin`, grants Super Admin capabilities (account management, homepage highlights, showcase). The seeded first administrator is promoted by `UPDATE ... WHERE id=1 AND role='admin'`. |
| `photo_path` | `VARCHAR(255)` | yes | `NULL` | `avatars/<token>.<ext>`; `NULL` means no photo yet (Google import allowed), empty string means explicitly removed. |
| `created_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP` | |
| `updated_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

Keys / indexes: `PRIMARY KEY (id)`, `UNIQUE (email)`,
`UNIQUE KEY uq_users_roll_number (roll_number)`.

### `user_bans`

Time-boxed account restrictions. At most one interval per user (latest chosen
interval replaces the row). The application restricts sign-in and check-in while
`ban_start <= now < ban_end`; expired rows have no effect.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `user_id` | `INT UNSIGNED` | no | | Primary key; FK `fk_ban_user` → `users.id` `ON DELETE CASCADE`. |
| `ban_start` | `BIGINT` | no | | Unix epoch seconds. |
| `ban_end` | `BIGINT` | no | | Unix epoch seconds, must be after `ban_start`. |

### `login_limits`

One counter per account across devices and identifiers. Ten failed password
attempts in a five-minute window pause password sign-in until the window ends.
The next attempt starts a fresh window. Successful password sign-in or recovery clears the row.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `user_id` | `INT UNSIGNED` | no | | Primary key; references `users.id` with `ON DELETE CASCADE`. |
| `attempts` | `TINYINT UNSIGNED` | no | | Attempts reserved in the current window, capped at 10. |
| `window_start` | `BIGINT` | no | | Unix time in seconds, measured by the database. |

### `password_reset_codes`

One-time codes for password recovery / email change. Only a hash of the
six-digit code is stored.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` | no | auto-increment | Primary key. |
| `user_id` | `INT UNSIGNED` | no | | FK `fk_password_reset_user` → `users.id` `ON DELETE CASCADE`. |
| `otp_hash` | `VARCHAR(255)` | no | | `password_hash()` of the 6-digit code. |
| `attempts` | `TINYINT UNSIGNED` | no | `0` | Wrong-code guesses; max 5 in app. |
| `expires_at` | `DATETIME` | no | | Issued for `NOW() + 10 minutes`. |
| `used_at` | `DATETIME` | yes | `NULL` | Set when verified, consumed, superseded or failed. |
| `created_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP` | Used for request rate limits and cleanup (rows older than 1 day are removed when a new code is requested). |

Keys / indexes: `PRIMARY KEY (id)`,
`INDEX idx_password_reset_user (user_id, created_at)`.

### `events`

Event programme entries.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` | no | auto-increment | Primary key. |
| `title` | `VARCHAR(160)` | no | | |
| `category` | `VARCHAR(30)` | no | `'Community'` | One of the application categories: `Technology`, `Design`, `Music`, `Sports`, `Business`, `Culture`, `Community`. |
| `description` | `TEXT` | no | | |
| `venue` | `VARCHAR(180)` | no | | |
| `starts_at` | `DATETIME` | no | | Must be before `ends_at` (validated in app). |
| `ends_at` | `DATETIME` | no | | |
| `capacity` | `INT UNSIGNED` | no | `50` | Seat limit enforced against active registrations. |
| `image_path` | `VARCHAR(255)` | yes | `NULL` | Cover image reference (`uploads/events/<token>.<ext>` or a legacy path). |
| `status` | `ENUM('draft','published','completed')` | no | `'draft'` | Only `published` (and `completed` where applicable) events are public; live/completed state is derived from status and times. |
| `created_by` | `INT UNSIGNED` | no | | FK `fk_events_creator` → `users.id` `ON DELETE RESTRICT` (an administrator with events cannot be deleted). |
| `created_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP` | |
| `updated_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

Keys / indexes: `PRIMARY KEY (id)`, `INDEX idx_events_status_date (status, starts_at)`.

### `homepage_highlights`

Optional configuration for the two featured cards on the landing page. Empty
table means the homepage chooses flows automatically.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `slot` | `TINYINT UNSIGNED` | no | | Primary key; the app uses slots `1` and `2`. |
| `display_mode` | `VARCHAR(12)` | yes | `NULL` | `'automatic'` (rotating selection) or `'permanent'` (pinned choice); `NULL` is treated as automatic unless an event was pinned. |
| `label` | `VARCHAR(24)` | no | | Card label, currently `Event 1` / `Event 2`. |
| `event_id` | `INT UNSIGNED` | yes | `NULL` | Pinned event; FK `fk_homepage_event` → `events.id` `ON DELETE SET NULL`. |
| `is_hidden` | `TINYINT(1)` | no | `0` | `1` hides that card. |

### `event_registrations`

One row per user/event pair. The unique key `(event_id, user_id)` means a user
can hold at most one state per event.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` | no | auto-increment | Primary key. |
| `event_id` | `INT UNSIGNED` | no | | FK `fk_reg_event` → `events.id` `ON DELETE CASCADE`. |
| `user_id` | `INT UNSIGNED` | no | | FK `fk_reg_user` → `users.id` `ON DELETE CASCADE`. |
| `attendee_name` | `VARCHAR(100)` | yes | `NULL` | Name printed/used for this registration (defaults to the account name). |
| `pass_token` | `CHAR(64)` | yes | `NULL` | Unique QR token (`uq_pass_token`); issued for active registrations. |
| `pass_code` | `CHAR(12)` | yes | `NULL` | Unique manual check-in code (`uq_pass_code`). |
| `checked_in_at` | `DATETIME` | yes | `NULL` | Set once at door check-in. |
| `checked_in_by` | `INT UNSIGNED` | yes | `NULL` | Administrator who checked the pass in; FK `fk_checkin_admin` → `users.id` `ON DELETE SET NULL`. |
| `interest_status` | `ENUM('interested','registered','cancelled')` | no | `'interested'` | `interested` = saved for later (no seat); `registered` = confirmed seat and pass; `cancelled` = cancelled registration. Only `registered` counts toward capacity and attendance. |
| `created_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP` | |
| `updated_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | |

Keys / indexes: `PRIMARY KEY (id)`,
`UNIQUE KEY unique_event_user (event_id, user_id)`,
`UNIQUE KEY uq_pass_token (pass_token)`, `UNIQUE KEY uq_pass_code (pass_code)`,
`INDEX idx_registration_status (interest_status, event_id)`,
`INDEX idx_registration_user (user_id, interest_status)`.

### `feedback`

Post-event rating and comment. A user may submit one feedback per event
(enforced in app).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` | no | auto-increment | Primary key. |
| `user_id` | `INT UNSIGNED` | no | | FK `fk_feedback_user` → `users.id` `ON DELETE CASCADE`. |
| `event_id` | `INT UNSIGNED` | yes | `NULL` | FK `fk_feedback_event` → `events.id` `ON DELETE SET NULL`; deleting an event keeps feedback but unattaches it. |
| `rating` | `TINYINT UNSIGNED` | no | | 1–5; checked by `chk_feedback_rating CHECK (rating BETWEEN 1 AND 5)` and in app. |
| `message` | `TEXT` | no | | 5–2000 characters in app. |
| `created_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP` | |

### `event_images`

Blob store for uploaded event cover images, so covers survive redeploys on
ephemeral hosts.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `CHAR(32)` | no | | Primary key; 32 lowercase hex characters (16 random bytes). |
| `mime` | `VARCHAR(30)` | no | | Validated image MIME (`image/jpeg`, `image/png`, `image/webp`). |
| `content` | `MEDIUMBLOB` | no | | Raw image bytes (application limit 5 MB). |
| `created_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP` | |

Referenced from `events.image_path` by the embedded token. When an event or its
image is replaced, the app removes the orphaned row (and any legacy file).

### `user_photos`

One profile photo per account (also used for Google profile-picture imports).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `user_id` | `INT UNSIGNED` | no | | Primary key; FK `fk_photo_user` → `users.id` `ON DELETE CASCADE`. |
| `token` | `CHAR(32)` | no | | Unique (`UNIQUE`); 32 lowercase hex characters. `avatar.php?t=<token>` checks the viewer is the owner or an administrator. |
| `mime` | `VARCHAR(30)` | no | | `image/jpeg`, `image/png` or `image/webp`. |
| `content` | `MEDIUMBLOB` | no | | Raw image bytes (application limit 2 MB). |

### `user_interests`

Chosen categories used for event recommendations.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `user_id` | `INT UNSIGNED` | no | | Part of composite primary key; FK `fk_interest_user` → `users.id` `ON DELETE CASCADE`. |
| `category` | `VARCHAR(30)` | no | | Part of composite primary key; values restricted in app to the same seven category names as `events.category`. |

Keys / indexes: `PRIMARY KEY (user_id, category)`.

### `email_outbox`

Queue of optional registration confirmation emails drained by
`bin/send-mail.php` when SMTP is enabled.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | `INT UNSIGNED` | no | auto-increment | Primary key. |
| `registration_id` | `INT UNSIGNED` | yes | `NULL` | FK `fk_mail_registration` → `event_registrations.id` `ON DELETE SET NULL`. |
| `dedupe_key` | `VARCHAR(80)` | no | | Unique; prevents duplicate queued messages (for example `registration:<pass_code>`). |
| `recipient` | `VARCHAR(190)` | no | | Destination email address. |
| `subject` | `VARCHAR(190)` | no | | |
| `body` | `TEXT` | no | | Plain-text message. |
| `status` | `ENUM('pending','sent','skipped')` | no | `'pending'` | `skipped` is set for cancelled/replaced registrations before sending. |
| `attempts` | `TINYINT UNSIGNED` | no | `0` | Worker retries only while `attempts < 3`. |
| `created_at` | `TIMESTAMP` | no | `CURRENT_TIMESTAMP` | |
| `sent_at` | `DATETIME` | yes | `NULL` | Set when delivery succeeds. |

Keys / indexes: `PRIMARY KEY (id)`, `UNIQUE (dedupe_key)`,
`INDEX idx_mail_pending (status, attempts)`.

## Relationship and deletion rules

| Relationship | Cardinality | On parent delete |
|---|---|---|
| `users` → `user_bans` | 1 : 0..1 | `CASCADE` |
| `users` → `password_reset_codes` | 1 : many | `CASCADE` |
| `users` → `login_limits` | 1 : 0..1 | `CASCADE` |
| `users` → `user_photos` | 1 : 0..1 | `CASCADE` |
| `users` → `user_interests` | 1 : many | `CASCADE` |
| `users` → `events.created_by` | 1 : many | `RESTRICT` |
| `users` → `event_registrations.user_id` | 1 : many | `CASCADE` |
| `users` → `event_registrations.checked_in_by` | 1 : many | `SET NULL` |
| `users` → `feedback.user_id` | 1 : many | `CASCADE` |
| `events` → `event_registrations.event_id` | 1 : many | `CASCADE` |
| `events` → `feedback.event_id` | 1 : many | `SET NULL` |
| `events` → `homepage_highlights.event_id` | 1 : many (at most 2 rows) | `SET NULL` |
| `event_registrations` → `email_outbox.registration_id` | 1 : many | `SET NULL` |

`event_images` has no foreign-key link; the application deletes the matching
row when a cover is replaced or the event is removed.

## Portability requirements

If you use the provided MySQL/MariaDB DDL, the database must support:

- the MySQL wire protocol (PDO `pdo_mysql`), `utf8mb4`, `ENUM`, `MEDIUMBLOB`,
  `TIMESTAMP` auto-update columns and `CHECK` constraints;
- InnoDB transactions and foreign keys, including cascading deletes and
  `SET NULL` (the application relies on these for account/event deletion);
- `GET_LOCK()` for the optional mail worker's single-runner lock;
- `information_schema` queries used by `upgrade.sql`;
- a `max_allowed_packet` large enough for uploaded blobs (the app limits covers
  to 5 MB and avatars to 2 MB);
- consistent clocks/timezones between PHP and the database: event times are
  written by PHP using `APP_TIMEZONE`, while `NOW()` is used for password-reset
  expiry and outbox timestamps.

Managed MySQL-compatible services generally work when those features are
available. If a service does not enforce foreign keys or check constraints, the
application still validates inputs, but cascading deletes must then be handled
manually.

### Porting to another SQL engine

To build this model on a different relational database, map columns as follows
and keep the same keys, nullability and delete behaviour:

| MySQL type | Suggested generic type |
|---|---|
| `INT UNSIGNED AUTO_INCREMENT` | 32-bit unsigned integer identity / sequence |
| `TINYINT UNSIGNED` / `TINYINT(1)` | small integer / boolean |
| `BIGINT` | 64-bit integer (epoch seconds) |
| `VARCHAR(n)` | variable-length string with the same maximum length |
| `CHAR(n)` | fixed-length character string |
| `TEXT` | unbounded text |
| `MEDIUMBLOB` | binary large object (at least 16 MB capacity) |
| `ENUM(...)` | string with a `CHECK` constraint listing the same values |
| `DATETIME` / `TIMESTAMP` | timestamp without time zone (application sets audit values or uses database triggers/defaults) |

You would also need to adapt `config.php` (currently PDO MySQL only) and the
SQL dialect used in upgrade scripts and the mail worker lock.

## Initialising and maintaining the database

1. Create an empty database with `utf8mb4` / `utf8mb4_unicode_ci` (or import
   `database.sql`, which creates `event_management`).
2. Import `deploy/database.production.sql` for a clean production schema, or
   `database.sql` for a local demo. Importing an older database? Back it up and
   import `upgrade.sql`.
3. Replace the seeded administrator's credentials before public use (see
   [DEPLOYMENT.md](../DEPLOYMENT.md)).
4. Back up all tables, including `event_images` and `user_photos` (images are
   stored in the database, not in `uploads/`).
5. If you add a new column, update `deploy/database.production.sql`,
   `database.sql`, `upgrade.sql` and the runtime `CREATE/ALTER` helpers
   together so fresh and upgraded installations stay identical.

## Seed data

| Source | Contents |
|---|---|
| `database.sql` | Administrator `ADMIN001` (password `Admin@123`, email `admin@ems.test`, marked super admin) and three sample events (two published, one draft). Demo only. |
| `deploy/database.production.sql` | Administrator `ADMIN001` (password `Admin@123`, email `admin@eventms.local`, marked super admin) and **no events**. Change credentials immediately. |
| `bin/showcase.php` | Optional CLI import (requires a Super Admin) of five illustrative events and covers from `bin/showcase/` into an empty programme. Run `php bin/showcase.php` from the project root. |

No production credentials, personal data or provider hostnames are part of the
schema or seed files.
