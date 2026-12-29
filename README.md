# Tabulation System

An event judging application built with Laravel 13, PHP 8.3+, Blade, Livewire 4,
Tailwind CSS 4, and Vite 8. SQLite and MySQL/MariaDB are supported.

## Requirements

- PHP 8.3 or newer, with Laravel's required extensions, `mbstring`, `fileinfo`, and
  `gd` for PDF images and signatures.
- `pdo_sqlite` for SQLite and the automated browser fixtures; `pdo_mysql` for MySQL/MariaDB.
- Composer and Node.js 22.12+ or 24+ (Node 24 is used in CI).
- Apache/XAMPP or Laravel's development server.

Composer resolves dependencies against PHP 8.3 so the lockfile also works on the
minimum supported PHP version.

## Installation

```bash
git clone https://github.com/lebantinowin/tabulation.git
cd tabulation
composer install
npm ci
php -r "file_exists('.env') || copy('.env.example', '.env');"
php artisan key:generate
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate
npm run build
php artisan serve
```

Use `npm run dev` while editing frontend assets. Rebuild assets after Composer
updates to Livewire, since its JavaScript is bundled through Vite.

For an XAMPP installation in `C:\xampp\htdocs\tabulation`, set
`APP_URL=http://localhost/tabulation/public` in `.env`, enable Apache and the
appropriate database service, and open that URL. For a virtual host, use the
application's `public` directory as the document root.

## First administrator

For a new installation, run `php artisan db:seed --class=AdminUserSeeder` in a trusted terminal.
Enter an email and a unique password when prompted. Password entry is hidden.
Normal database seeding leaves administrator accounts alone. The dedicated
seeder refuses to create a second superadmin or overwrite an existing account,
including a recycled one.

## PDF signatures

The default PDF provides a blank space for a handwritten signature. To opt in
to a digital image, place a trusted replacement PNG at
`storage/app/private/admin-signatures/<admin-user-id>.png` on the server.
Use the numeric ID of the administrator who will sign. A PDF includes the
image only when that administrator is signed in and named as the signatory.
Anyone receiving the resulting PDF can extract the image. Keep signed files
private and keep the web server document root pointed at the public directory.

## MySQL / MariaDB

Create an empty database and a database-specific user, then configure `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=tabulation
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
```

Run `php artisan config:clear` and `php artisan migrate`. This creates the schema;
it does not transfer data from SQLite. Back up and transfer existing event data
before changing an installation's database connection. Keep credentials in the
ignored `.env` file.

## Scoring behavior

- Judges can submit scores only for contestants and criteria in their assigned event.
- Scores accept up to two decimal places and must be within the criterion's limits.
- A database constraint guarantees one score per judge, contestant, and criterion.
  Repeated submissions update the same row, and deleted cells are reused on resubmission.
- Offline edits are stored per application, judge, and event on the current browser.
  A score leaves the queue only after the server confirms success. Rejections are
  retained with their error message; newer edits cannot be erased by older acknowledgements.
- Keep using the same device and browser to recover pending scores. Browser storage
  errors are shown explicitly; clearing browser data removes local pending scores.
- Older unscoped offline queues are preserved for administrator review and are never
  automatically submitted under the current judge's account.

The weighted contribution of a criterion is:

```text
average submitted score / maximum points * criterion weight
```

Overall totals are rounded to two decimal places before ranking. Ties use standard
competition ranks (1, 2, 2, 4); unscored contestants have no rank. Results remain
provisional while judges are still submitting. Individual judge reports show the
judge's scores without administrator overrides.

Judges finalize complete score sheets after all pending edits have synced.
Administrators can finalize an event only when every judge's sheet is finalized
and criterion weights total 100%. Finalized results block scoring, score unlocks,
overrides, participant/criterion changes, and score resets. Administrators can
explicitly reopen results. Progress panels refresh every five seconds and show
saved, missing, and finalized counts separately.

## Verification

```bash
composer test
npm test
npm run build
npx playwright install chromium
npm run test:browser
```

Browser tests create their own SQLite fixture database under
`storage/framework/testing` and start and stop their own server. They never use
the database configured for the application. The browser fixture seeder refuses
to run outside `testing` or `e2e` environments.

On Windows, an installed Chrome can be used from PowerShell:

```powershell
$env:PHP_BINARY = 'C:\xampp\php\php.exe'
$env:E2E_BROWSER_CHANNEL = 'chrome'
npm run test:browser
```

Set `E2E_PORT` if port 8010 is occupied. PHP tests default to in-memory SQLite;
set `DB_CONNECTION`, `DB_DATABASE`, and connection credentials to run against a
**dedicated, disposable** MySQL/MariaDB test database. The concurrency test starts
ten PHP workers and runs only for MySQL/MariaDB. The test suite recreates that test
schema, so never point it at an application's database.

GitHub Actions checks PHP 8.3 and 8.5 with SQLite and MariaDB, JavaScript queue tests,
the production build, browser workflows, and dependency advisories.

## Deployment

Keep `.env` out of version control and use `APP_DEBUG=false` in production. Back up
the database before migrations. The score uniqueness migration stops if duplicate
legacy rows exist, so they can be reviewed and reconciled without deleting scores.
