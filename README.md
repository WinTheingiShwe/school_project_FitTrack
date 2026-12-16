# FitTrack

## Python analysis

`analysis/build_report.py` combines all three CSV analyses into a local HTML report
with Matplotlib charts, expandable tables, and downloadable summary CSVs. It reuses
the tested analysis functions and requires no Chart.js. See the Japanese walkthrough
for the demo command and private-data workflow. The PHP dashboard remains separate.

History pages have no CSV download button. This local checkout includes an authenticated
CSV endpoint for the selected month or all time, plus integration tests. Exports contain
only the signed-in user's records and preserve unknown values as blanks. See the
[Japanese walkthrough](analysis/README.md) for local export URLs and the
[analysis demo notes](docs/ANALYSIS_DEMO_JA.md) for a reproducible fictional-data demo.

Daily nutrition analysis exports calorie and protein totals with input coverage.
Unknown values and days without records remain distinct from recorded zero values.
Run `analysis/nutrition_analysis.py` with the fictional `analysis/sample_nutrition.csv`.

Monthly training analysis is also available: session counts, distinct training days,
recorded minutes, and duration coverage. Run `analysis/training_analysis.py` with
`analysis/sample_training.csv` using the same Python environment described below.

An independent Python analysis now reads a one-person weight CSV, calculates a
calendar-based seven-day moving average, and exports a Matplotlib chart and daily table.
The included sample is fictional. See [the Japanese walkthrough](analysis/README.md)
for setup, calculations, and interview explanations. Existing web charts remain unchanged.

A fitness tracking web application built with native PHP and PostgreSQL as a school project.

## Purpose

FitTrack aims to bring weight, workout, and meal records into one place so users can
review their fitness habits over time. Development starts with recording and editing
data, then adds account-based access and analysis built on those records.

## Development journey

The existing Git history records the foundation of this project:

| Stage | Work completed | Commit references |
| --- | --- | --- |
| Implementation approach | Started with a Laravel scaffold, then switched to native PHP | `3038a94`, `4d1182e`, `c016a8d` |
| Data foundation | Excluded local database credentials, added the initial schema and shared connection | `5e1343d`, `0d7ad06`, `eb04068` |
| Application structure | Added pages and shared navigation, then clarified the nutrition page structure | `de5d705`, `a11d529`, `c02320b` |
| First recording feature | Added weight recording, history, and editing | `fee111f` |

The next milestones extend this foundation. See the [development roadmap](docs/ROADMAP.md)
for their purpose, dependencies, and completion criteria.

## Project status

Features are being developed and published incrementally. The published version includes
accounts, personal weight/training/nutrition records, product selection, personal dashboards,
and community analytics. This update adds the shared UI, meal/workout editing,
monthly history filters, protein filtering, and save notifications.
History screens provide Apply and All time controls without a CSV download button.

See the [Japanese user guide](docs/USER_GUIDE_JA.md) for workflows and a short demo.

## Account milestone

- Register an account and sign in using a password hash stored in PostgreSQL.
- View your profile and update starting weight, goal weight, and goal dates.
- Protect profile access with a shared session check and form submissions with CSRF tokens.
- Rotate the session ID after authentication and clear the session on sign-out.

Login opens the profile. Weight, training, nutrition, product selection, and analytics
use shared authentication. Personal records and updates are scoped to the signed-in user.
This development version is not ready for public deployment: login rate limiting,
password recovery, and email verification are not implemented.

## Next milestones

1. Check the main workflows on physical mobile devices.
2. Add login rate limiting, password recovery, and email verification before public deployment.

## Community analysis milestone

Community analytics now uses shared authentication and suppresses each group metric
until its eligible population reaches ten users. Protein averages exclude incomplete
days, preserve recorded zero, and weight users equally. Future records are excluded.
Comparison values are also available in an HTML table, with a Chart.js failure message.
HTTP checks cover population thresholds, equal user weighting, missing personal values,
and private-data exclusion. The development record documents fictional-data browser
verification at desktop and mobile widths, including the chart-loading fallback.
See [the Japanese community analysis note](docs/GROUP_ANALYTICS_MILESTONE_JA.md).

## Personal analysis milestone

The dashboard summarizes the signed-in user's selected month: weight and a trailing
seven-day average, distinct training days and recorded minutes, daily nutrition, and
recording coverage. Missing measurements remain missing; incomplete protein days are
excluded from the protein average. Daily source values are available in an HTML table.
The current month is marked as incomplete for comparisons with a completed month.

Run `php tests/dashboard_analytics_test.php` for calendar calculation checks.
The HTTP suite also verifies database aggregation, account isolation, empty months,
malformed filters, and rejected guest/deleted-account access. Fictional-data browser
previews verify desktop charts, 390px/320px layouts, and the Chart.js failure fallback.
The shared UI uses a collapsible navigation menu on mobile widths.
See [the Japanese analysis note](docs/DASHBOARD_MILESTONE_JA.md).

## Product selection milestone

Choose a store and filter by protein or calories. Select today or an earlier meal date
before adding a product to your private nutrition history. Each click records one catalog serving. Nutrients come from the database, not
submitted form values; unknown protein remains unknown. Missing or invalid calories
cannot be added. Price labels retain their original currency and tax text.

The catalog uses migrations 002 and 003. CSV snapshots now contain 87 LAWSON and
65 7-Eleven products with official photo and source URLs. Product cards show images,
availability notes, and a fallback for unavailable images. A 31-row official FamilyMart
snapshot extends the catalog. The UI shows only products with approved
official photo and source URLs across all three stores; there is no photo-filter checkbox.
Filter by minimum protein, maximum calories, or both. Protein searches rank higher amounts first and exclude unknown protein values.
Use `scripts/import_products.php` to validate or import CSVs without replacing IDs.
See [CSV import and photo verification](docs/PRODUCT_PHOTOS_JA.md) for commands,
coverage, sources, and the remaining legacy-data limitations.

## Nutrition milestone

Manually record food, date, calories, and optional protein. History and today's summary
are private to the signed-in user. Calories are summed by date; protein totals are shown
only when every entry has a value. Unknown protein is distinct from a recorded zero.
Entry counts count foods, not meals. Values refer to the amount eaten.

Apply `database/migrations/002_nutrition_records.sql` after the base schema.
It preserves existing tables and data and creates the product table needed by the foreign
key. Product media fields are added by migration 003.
See [the Japanese nutrition note](docs/NUTRITION_MILESTONE_JA.md) for examples and checks.

## Training milestone

Record personal workout sessions with optional duration. The last-six-month chart and
source table distinguish session count from distinct training days. The monthly recorded
minutes and all-time average exclude unknown duration and show no value when all durations
are missing. Coverage counts explain how many sessions have recorded duration.

Apply `database/migrations/001_training_records.sql` after the base schema, including on
an existing account/weight installation. It preserves existing training records and can
be run again. No migration was applied to real user data during development testing.
See [the Japanese training note](docs/TRAINING_MILESTONE_JA.md) for definitions and checks.

## Personal weight tracking

- Save one weight per user per day; saving that date again replaces its weight.
- Edit or delete your own entries using CSRF-protected forms.
- Keep other daily data when deleting a weight measurement.
- Review history, a trend chart, and change from the first to latest measurement.
- Show no change comparison until at least two dates are recorded.

Inputs accept dates up to today and weights from 1–300 kg with up to two decimal places.
The server date determines today. This is an input rule, not a health assessment.
See the [Japanese development note](docs/WEIGHT_MILESTONE_JA.md) for the calculation
and verification details.

## Technology stack

- PHP (native PHP; no framework)
- PostgreSQL
- HTML, CSS, and JavaScript

## Project structure

```text
database/      Database schema
includes/      Shared PHP code and database connection
pages/         Application pages
public/        Stylesheets and other browser assets
tests/         HTTP integration checks and test router
index.php      Redirects to sign-in
```

## Local setup

1. Install PHP 8+ with the PDO PostgreSQL and mbstring extensions and start PostgreSQL.
2. Create a development database and apply `database/schema.sql`, then the SQL files in
   `database/migrations/` in numbered order.
3. Create `config/database.php` with a PDO connection assigned to `$pdo`.
   This file is excluded from Git because it contains local credentials.
4. From the project root, run `php -S localhost:8000`.
5. Open `http://localhost:8000/` and select **Create Account**.

The account and weight flows use the existing `users` and `daily_records` tables;
no schema migration is required for these milestones.

## Verification

Run `php tests/auth_http_test.php` against your local development database.
The test requires permission to create a disposable PostgreSQL schema and starts a
short-lived HTTP server on a loopback port. It checks registration, password hashing,
login, session rotation, profile access, validation, CSRF rejection, account isolation,
logout, invalidated accounts, personal weight CRUD, training records and summaries,
nutrition entry with daily totals, and catalog filtering and product registration. It also verifies malformed
input, same-day replacement, cross-user isolation, and preservation of other daily data.
Test data and sessions are removed afterwards;
existing application tables are not modified.

On 2026-11-24, all 799 HTTP checks for the release passed. CSV export is not included;
the suite verifies that history screens have no download button. Dashboard calculation
checks, PHP syntax checks, and both JavaScript syntax checks also passed.
All ten screens were checked using fictional-data browser previews at 1440, 390, and
320 px, including navigation and weight edit/cancel behavior. Physical mobile devices
remain unverified. See [the shared UI notes](docs/UI_REFRESH_JA.md).

## Development approach

Changes are published in small, feature-focused commits. Each update should include
the PHP, styles, and database changes it needs, with checks performed before publishing.
Milestones follow functional dependencies rather than a daily posting schedule.
Each completed milestone documents the problem addressed, the resulting behavior,
and the checks performed. Existing commits remain part of the development history.
