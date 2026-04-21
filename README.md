# Stamp Duty Calculator

A browser-based Stamp Duty Land Tax (SDLT) calculator for residential property purchases in England. Supports standard rates, first-time buyer relief, and the additional property surcharge.

## Requirements

- PHP 8.2+
- Composer
- Node.js 18+ and npm

## Getting started

```bash
git clone <repo-url>
cd stamp-duty-calculator

composer install
npm install

cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate

composer run dev
```

Open http://localhost:8000.

That's it — no further configuration is needed. The app uses SQLite out of the box.

## Running the tests

```bash
php artisan test
```

## Example inputs and expected outputs

These can be verified against [HMRC's calculator](https://www.tax.service.gov.uk/calculate-stamp-duty-land-tax/#/intro).

| Purchase price | Buyer type | Expected SDLT |
|---------------|------------|---------------|
| £300,000 | Standard | £5,000 |
| £400,000 | First-time buyer | £5,000 |
| £500,000 | First-time buyer | £10,000 |
| £500,001 | First-time buyer | £15,000 (cap exceeded — standard rates apply) |
| £200,000 | Additional property | £11,500 |
| £2,000,000 | Standard | £153,750 |

## Rates in use

Effective 1 April 2025 (post-reversion of temporary reliefs):

**Standard:**
- Up to £125,000 — 0%
- £125,001 to £250,000 — 2%
- £250,001 to £925,000 — 5%
- £925,001 to £1,500,000 — 10%
- Above £1,500,000 — 12%

**First-time buyer** (price ≤ £500,000):
- Up to £300,000 — 0%
- £300,001 to £500,000 — 5%
- Above £500,000 — standard rates apply, no relief

**Additional property:** standard rates + 5% surcharge on every band (effective 31 October 2024)

Rate bands live in `config/sdlt.php`. Updating rates requires no code changes.

## Process notes

See [PROCESS.md](PROCESS.md) for a breakdown of how long this took, how AI tooling was used, how the maths was verified, and the judgement calls made along the way.

## Architecture notes

- `app/Services/StampDutyCalculatorService.php` — pure calculation service; same inputs always produce same outputs, no side effects
- `config/sdlt.php` — all rate data; code-free to update when HMRC changes rates
- `app/Http/Controllers/StampDutyController.php` — renders the Inertia page and handles the `POST /calculate` JSON endpoint
- `resources/js/pages/calculator.tsx` — React frontend; fetches results via AJAX without a full page reload
