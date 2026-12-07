# Attendance XML Manager

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5-7952B3?logo=bootstrap&logoColor=white)
![Storage](https://img.shields.io/badge/Storage-Local--first-blue)

**Transform raw attendance XML exports into filtered, structured and downloadable reports.**

Attendance XML Manager is a standalone Laravel application designed for processing ZKTeco uFace800-style attendance exports without a database or external attendance service.

## Why this project?

Raw attendance exports can contain many dates, machines, employee PINs and repeated records. Manually separating these records is time-consuming and error-prone. This tool provides a repeatable workflow for selecting, inspecting and exporting the required records while preserving source data.

## Highlights

| Capability | Description |
| --- | --- |
| Multi-file ingestion | Upload multiple XML files in a session-isolated batch |
| Precise filtering | Select dates, inclusive ranges, exact PINs, machines and source files |
| Data integrity | Preserve leading zeros and repeated rows; report invalid dates |
| Preview | Inspect matching records, counts and summaries before exporting |
| Flexible exports | Generate XML, XLSX, combined Excel and daily ZIP bundles |
| Privacy | Store uploads and reports locally outside the public directory |

## Architecture

```mermaid
flowchart TD
    A[XML uploads] --> B[Validation and streaming parsing]
    B --> C[Private batch storage]
    C --> D[Date, PIN, machine and source filters]
    D --> E[Paginated preview]
    D --> F[XML export]
    D --> G[Excel export]
    D --> H[ZIP bundle]
```

## Technology stack

- Laravel 12 and PHP 8.3+
- Blade, Bootstrap 5 and Vite
- XMLReader for streaming XML processing
- PhpSpreadsheet for Excel reports
- PHP ZIP extension for archive generation
- PHPUnit for automated testing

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
- Laragon with 64-bit PHP 8.3+ (required by the current dependency lock file)
- Composer 2
- Node.js LTS and npm
- PHP extensions: `dom`, `xml`, `xmlreader`, `xmlwriter`, `simplexml`, `zip`, `intl`, `mbstring`, `fileinfo`, `gd`
- No MySQL, Redis or external service is required
- Set `upload_max_filesize` and `post_max_size` in Laragon's active `php.ini` to accommodate the configured upload limit and batch size

## Windows / Laragon installation

```bat
cd C:\laragon\www
git clone https://github.com/khanaabidabdal/attendance-manager.git
cd attendance-manager
composer install
copy .env.example .env
php artisan key:generate
php artisan config:clear
npm ci
npm run build
php artisan serve --host=127.0.0.1
```

If the repository is private, authenticate with an authorized GitHub account before cloning. Open `http://127.0.0.1:8000`. Do not bind the development server to the office network.

Enable `extension=zip` in the active Laragon `php.ini` if not already enabled, restart Laragon PHP, and verify with:

```bat
php --ini
php -m
```

### Troubleshooting PHP on Windows

Check the CLI runtime with `php -v`, `where.exe php` and `composer --version`. If VS Code still uses an older PHP installation after switching Laragon versions, prepend the correct PHP directory to the current PowerShell session:

```powershell
$env:Path = "C:\laragon\bin\php\<your-php-8.3-folder>;" + $env:Path
php -v
composer --version
php -m | Select-String "^zip$"
```

Replace the placeholder with your installed folder name. If ZIP is missing, locate the active configuration with `php --ini` and uncomment `extension=zip`. Do not bypass platform requirements or run `composer update` merely to resolve a local runtime mismatch.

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

## Engineering validation

The development acceptance report recorded 23 passing tests and 127 assertions, including a synthetic workload of 250,000 records across 11 files. The reported processing time was approximately 2.69 seconds in that development environment; this is not a guaranteed performance target.

## Contributions

Bug reports and improvement proposals are welcome. Use synthetic fixtures when reporting issues, and never attach real employee records or confidential exports. Run the automated tests and frontend build before submitting changes.

## Author

**Khan Aabid Abdal** — [GitHub profile](https://github.com/khanaabidabdal)

