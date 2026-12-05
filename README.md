# Attendance XML Manager

A standalone, local-first Laravel 12 application for analyzing ZKTeco uFace800 attendance exports. Uploads and generated reports stay on the local computer; no external attendance service is used.

## Features

- Session-isolated multiple XML uploads and drag-and-drop selection
- Strict DD/MM/YYYY date validation and invalid-row reporting
- Duplicate-row reporting without deletion
- Exact PIN filtering (comma-separated, leading-zero safe), machine filtering, and optional date filtering
- Preview counts, employee/source/machine summaries, and pagination
- Single-date and inclusive date-range filtering
- Per-source XML and Excel reports, combined Excel workbooks, and daily ZIP bundles
- Optional PIN-separated output files
- Formula-injection protection and XXE/DTD rejection
- Local-only file storage outside `public`
- Bootstrap 5 interface with locally bundled assets

## Requirements

- Windows 10/11
- Laragon with PHP 8.2+ (development PHP 8.3)
- Composer 2
- Node.js LTS and npm
- PHP extensions: `dom`, `xml`, `xmlreader`, `xmlwriter`, `simplexml`, `zip`, `intl`, `mbstring`, `fileinfo`, `gd`
- No MySQL, Redis or external service is required
- Set `upload_max_filesize` and `post_max_size` in Laragon's active `php.ini` to accommodate the configured upload limit and batch size

## Windows / Laragon installation

```bat
cd C:\laragon\www
git clone https://github.com/<OWNER>/attendance-xml-manager.git
cd attendance-xml-manager
composer install --no-dev --optimize-autoloader
copy .env.example .env
php artisan key:generate
php artisan config:clear
npm install
npm run build
php artisan serve --host=127.0.0.1
```

Replace `<OWNER>` with the private repository owner's GitHub username. Ask the repository owner to grant the office account access before cloning. Open `http://127.0.0.1:8000`. Do not bind the development server to the office network.

Enable `extension=zip` in the active Laragon `php.ini` if not already enabled, restart Laragon PHP, and verify with:

```bat
php --ini
php -m
```

## Configuration

| Setting | Default | Purpose |
|---|---:|---|
| `APP_TIMEZONE` | Asia/Riyadh | Application timezone |
| `ATTENDANCE_MAX_UPLOAD_KB` | 10240 | Maximum individual file size |
| `ATTENDANCE_MAX_FILES` | 20 | Maximum files per batch |
| `ATTENDANCE_MAX_RANGE_DAYS` | 366 | Maximum export range |
| `ATTENDANCE_TEMP_HOURS` | 24 | Temporary batch retention |

The application uses file sessions and file caching. Uploaded and generated files are stored beneath `storage/app/private/attendance`, outside the public directory.

## Usage

1. Upload one or more `.xml` exports.
2. Review validation, date and duplicate counts.
3. Optionally enter exact PINs separated by commas, choose machines, select a date/range, and narrow source files. Leave date mode at **All dates** and PINs blank to include all valid attendance rows.
4. Preview matching attendance rows.
5. Export XML, Excel or a daily ZIP bundle. Choose **Separate selected PINs** to generate one file per entered PIN.

PIN matching is exact: `3936` does not match `13936` or `39360`, and `003936` remains a separate string value. Filename conventions retain the original source base and add `_YYYY-MM-DD`, `_YYYY-MM-DD_to_YYYY-MM-DD`, or `_PIN-<PIN>` as appropriate. Repeated original filenames are individually retained and collision-safe in bundles.

## Testing

```bat
php artisan test
npm run build
composer validate
```

Synthetic fixtures are included under `tests/Fixtures`. The suite covers strict dates, malformed XML/DTD rejection, exact PIN and machine filtering, export filtering, and analysis of 250,000 records across 11 synthetic source files. Run it on PHP with the required extensions enabled.

## Cleanup

Use **Clear batch** in the dashboard to remove the current session's batch. Remove expired batches with:

```bat
php artisan attendance:cleanup
```

## Privacy and Git

Do not commit `.env`, real XML exports, employee identifiers, generated XLSX/XML/ZIP files or credentials. The private upload area is under `storage/app/private/attendance`.

## Known limitations

- No database is used in V1.
- No employee identity lookup or attendance-hour calculation is performed.
- Compatibility with office import software must be verified by an actual test import.
