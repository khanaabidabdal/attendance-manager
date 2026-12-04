# Attendance XML Manager

A local-first Laravel 12 application for analyzing ZKTeco uFace800-style XML attendance exports and generating XML, XLSX and ZIP reports.

## Features

- Session-isolated multiple XML uploads and drag-and-drop selection
- Strict DD/MM/YYYY date validation and invalid-row reporting
- Duplicate-row reporting without deletion
- Single-date and inclusive date-range filtering
- XML, XLSX and daily/combined ZIP exports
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

## Windows / Laragon installation

```bat
cd C:\laragon\www
git clone <PRIVATE_REPOSITORY_URL> attendance-xml-manager
cd attendance-xml-manager
composer install
copy .env.example .env
php artisan key:generate
php artisan config:clear
npm install
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`. Enable `extension=zip` in the active Laragon `php.ini`, restart Laragon PHP, and verify with:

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

The application uses file sessions and file caching. Uploaded and generated files are stored beneath `storage/app/attendance`, outside the public directory.

## Usage

1. Upload one or more `.xml` exports.
2. Review validation, date and duplicate counts.
3. Select a date or inclusive range and source files.
4. Preview matching attendance rows.
5. Export XML, Excel or a ZIP bundle.

Filename conventions follow the original source filename plus `_YYYY-MM-DD` or `_YYYY-MM-DD_to_YYYY-MM-DD`.

## Testing

```bat
php artisan test
npm run build
composer validate
```

Synthetic fixtures are included under `tests/Fixtures`. The suite includes strict dates, XXE rejection, formula-injection protection, exports and a 200,000-row parser test.

## Cleanup

Use **Clear batch** in the dashboard to remove the current batch. Expired batches can be removed with a scheduled call to `TemporaryFileService::cleanupExpired()`.

## Privacy and Git

Do not commit `.env`, real XML exports, employee identifiers, generated XLSX/XML/ZIP files or credentials. The private upload area is under `storage/app/attendance`.

## Known limitations

- No database is used in V1.
- No employee identity lookup or attendance-hour calculation is performed.
- Compatibility with office import software must be verified by an actual test import.
