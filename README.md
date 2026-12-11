# Import/Export Center

Batched CSV and Excel import for a product catalogue, with column mapping, per-row validation, a downloadable error report and a run that can be resumed after a failure. Export goes the other way, with the columns you choose.

Built by Abdallah Elhasany | عبدالله الحسني. Laravel 13, PHP 8.3, SQLite for the demo (migrations are MySQL compatible).

## What it does

- **Upload** a `.csv` or `.xlsx` file (comma, semicolon, tab or pipe separated CSV is detected from the header, ignoring separators inside quoted cells, UTF-8 with or without BOM).
- **Map columns** to product fields (SKU, name, category, price, stock, active). Headers are matched automatically; you can change any of them.
- **Import in batches** through queued jobs. The run page shows rows done, failed and remaining and updates live.
- **Validate every row.** A bad row never stops the run. The error report names the row, the column and the reason, and can be downloaded as CSV.
- **Resume.** If the worker dies or a batch fails, the run continues from the last committed batch.
- **Re-import safely.** Rows are matched by SKU, so importing the same file twice creates nothing new; unchanged rows are counted as unchanged.
- **Export** products to CSV or XLSX with chosen columns, optional category and active-only filters. An export can be imported again as it is.
- **History** of every import with status, counts and the error file.

## How resuming works

One queued job handles one batch (25, 100, 250 or 500 rows) and runs inside one database transaction. Inside that transaction the job writes the products, records row errors, updates the counters and moves the cursor (the last committed file row). Either all of it commits or none of it does.

If the worker is killed or an exception is thrown, the transaction rolls back and the cursor stays on the last committed batch. The job retries three times with a short backoff, then the run is marked `failed`. A run that is queued or running but has not moved for two minutes shows as `stalled`. In both cases the owner presses **Resume**, or an operator runs `php artisan imports:resume`, and the import continues at `cursor + 1`. It never starts from row 1.

No row can be duplicated:

- Product writes are upserts by SKU (SKU is trimmed and upper-cased).
- Error rows have a unique key on run, row and column, so a replayed batch cannot record a problem twice.
- The run row is locked for the duration of a batch, so two workers cannot process the same batch at once.

Blank rows are skipped and counted separately. Row numbers in the report are real file row numbers (the header is row 1).

An empty optional cell (category, stock, active) means "not provided": a new product gets the default, an existing product keeps its stored value.

## Setup

```bash
composer setup        # install, .env, key, sqlite file, migrate, seed demo data
composer dev          # http://127.0.0.1:8008
composer worker       # in a second terminal: processes the import queue
```

Demo accounts (password `password`): `admin@example.test` (sees every user's imports) and `member@example.test`.

Sample files are in `database/samples/`: `products-sample.csv` (60 rows, 6 of them invalid, so the error report has something to show) and `products-sample.xlsx`.

```bash
php artisan imports:resume          # re-queue every failed or stalled import
php artisan imports:resume 12       # one run
php artisan test
```

Without a running worker the run stays `queued`. For production use a real queue driver and a process manager (Supervisor, systemd) for `queue:work`.

## Configuration

`config/imports.php`, all optional environment overrides: `IMPORTS_MAX_UPLOAD_KB` (default 10240), `IMPORTS_BATCH_SIZE` (default 100), `IMPORTS_STALL_AFTER` seconds (default 120), `IMPORTS_DISK`.

## Structure

| Path | Role |
|---|---|
| `app/Imports/SpreadsheetReader.php` | Streams CSV/XLSX rows with real row numbers (OpenSpout) |
| `app/Imports/RowValidator.php` | Per-row validation with readable reasons |
| `app/Imports/ImportBatchProcessor.php` | One batch, one transaction, cursor and counters |
| `app/Imports/ProductRowWriter.php` | Idempotent upsert by SKU |
| `app/Actions/*` | Create from upload, start, resume |
| `app/Jobs/ProcessImportBatch.php` | Queue job, chains the next batch |
| `app/Exports/*` | Product export and error report writers |
| `app/Policies/ImportRunPolicy.php` | Owners and admins only |

## Limits worth knowing

- Reading a batch skips earlier rows of the file, so the cost of one batch grows with its position in the file. This is fine for tens of thousands of rows; for millions, store a byte offset for CSV.
- Only the first sheet of an XLSX is read.
- The importer targets one entity (products). Adding another means a new schema, validator and writer.
