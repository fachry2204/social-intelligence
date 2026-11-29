# Hosting deployment preparation

This source package includes built frontend assets. It excludes vendor, node_modules,
local .env, database records, tokens, certificates, cache and logs. It has not been
deployed until a destination domain and hosting account are selected.

## Server requirements from this application

- PHP compatible with composer.lock (application constraint PHP ^8.2), Composer,
  MySQL/MariaDB, HTTPS, SSH/terminal or equivalent deployment execution.
- PHP extensions required by Composer; run composer check-platform-reqs on the host.
- Document root must point at the application's public directory. Never expose
  the repository root or place .env in a publicly served directory.
- Persistent database queue worker preferred; scheduler must execute every minute.
- Review production dependency support/security before exposing the application.

## Fresh installation

Extract the package outside the public document root. Copy infra/hosting.env.example
to .env on the host and replace YOUR_DOMAIN and database credentials there.
Configure the domain document root to the extracted public directory. Built frontend
assets are already in public/build; Node.js is not needed to serve the application.

Run from the extracted application directory:

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
composer check-platform-reqs
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan view:cache
```

These are instructions for a NEW database. For an existing installation, back up
the database and .env first and preserve APP_KEY. Changing APP_KEY would prevent
decrypting previously stored API tokens. A data migration is a separate step;
the source ZIP does not contain the existing local account or collected data.

Storage and bootstrap/cache must be writable by the PHP account. Use host-specific
ownership/permissions; do not grant global write permission.

Create a user through registration, then assign the intended administrator role
through the server terminal after confirming that user's exact username. No default
administrator password is bundled. Local login credentials do not automatically
exist in a fresh hosting database.

## Worker and scheduler

Use the hosting process manager to keep this command running from the application:

```sh
php artisan queue:work database --sleep=3 --tries=1 --timeout=120
```

Configure a cron entry using the host's PHP executable and actual application path:

```cron
* * * * * cd /ABSOLUTE/APP/PATH && /PATH/TO/php artisan schedule:run >> /ABSOLUTE/APP/PATH/storage/logs/scheduler.log 2>&1
```

If a shared host cannot run persistent workers, confirm its execution limits before
using periodic queue:work --stop-when-empty with a non-overlapping lock. Long collections
may be interrupted by shared-host process limits. Do not set QUEUE_CONNECTION=sync
for the date-range news collector; its chained jobs require an asynchronous queue.

## Polaris and Domain Lookup

In Plesk, set **Hosting Settings → Document root** to the application's `public` directory. Use **Scheduled Tasks** for the Laravel scheduler and a persistent worker where the hosting plan supports it. Back up the database before updating; run `php artisan migrate --force` with the same PHP version used for the site.

MataDunia uses Leaflet with public map tiles; if you enforce CSP, allow `https://tile.openstreetmap.org` in `img-src`. The location field supports preset names and explicit latitude/longitude, not general address geocoding. MataDunia loads Google News RSS over outbound HTTPS, with a World feed and selected country editions. It refreshes every five minutes while visible; the server caches each edition for five minutes. A country edition is an editorial selection, not an event-location filter. These feeds do not write to the workspace news archive. Pins show approximate city centers when exactly one supported city is mentioned in the title, not verified event coordinates. The starter public webcam catalog in `resources/js/lib/publicCameras.json` links to operator pages, not embedded streams or exhaustive coverage. Rebuild after catalog changes. The global earthquake layer uses the USGS M2.5+ seven-day GeoJSON feed (outbound HTTPS to `earthquake.usgs.gov`, five-minute cache). It is informational and not an early warning service. No live aviation, BTS or energy feed is bundled.

Domain Lookup requires outbound HTTPS access to `dns.google` from PHP. Domain names are sent to Google Public DNS; do not submit confidential names. Verify with a public domain in a test project.

## Meta and verification

Enter Meta credentials privately on the server. Register exact production HTTPS
callbacks in Meta Developer and update application URLs/domains there. Hosting the
application does not grant public-content permission; leave approval flags false
until approval is verified.

Verify HTTPS login, registration, per-user data isolation, API callbacks, queue jobs
and scheduler. Verify /.env and /composer.json are not publicly readable. Do not use
production test runs that reset or seed a real database with demo fixtures.
