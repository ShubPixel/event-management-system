# Security Policy

## Supported versions

Only the latest commit on `main` is supported with security fixes.

## Reporting a vulnerability

Please **do not open a public issue** for security problems. Use GitHub's private
vulnerability reporting instead:

<https://github.com/ShubPixel/event-management-system/security/advisories/new>

Include the affected page or file, clear reproduction steps and the impact you
believe the issue has. Please allow up to 5 business days for an initial
response before disclosing the issue publicly.

## Deployment guidance

- Never commit `.env`, `.deploy/`, database dumps or real credentials. The
  repository ignores these paths; keep it that way.
- Store production secrets only in the environment or secret settings of the
  hosting provider **you** choose. See `DEPLOYMENT.md`.
- This repository does not include a live site, shared database or real
  credentials. Each deployment must use its own database and accounts.
- Replace the demo administrator credentials from `database.sql` /
  `deploy/database.production.sql` immediately on any non-local deployment and
  use a strong, unique password.
- Use a dedicated database user limited to the application database instead of
  a root or admin account where the provider allows it.
- Keep Composer dependencies updated and review `composer.lock` changes.
- Serve the site over HTTPS and leave `display_errors` off in production.

## Scope

In scope: the source code in this repository, including deployments you create
from it.

Out of scope: third-party platforms and services (your hosting provider,
database provider, email provider, Google), independently operated instances
not controlled by the repository maintainer, automated scanning that degrades
service availability, spam or social engineering, and reports that require
access to a tester's own account only.
