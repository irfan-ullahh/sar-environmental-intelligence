# Contributing to Elite Vision

Thanks for your interest in improving Elite Vision! This guide covers the local workflow, coding standards and review expectations.

## Getting Started

```bash
git clone https://github.com/irfan-ullahh/sar-environmental-intelligence.git
cd sar-environmental-intelligence
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan serve
```

Optionally set `VITE_MAPBOX_TOKEN` in `.env` to enable interactive maps.

## Development Workflow

1. **Fork** the repository and create a topic branch: `feat/short-description`, `fix/short-description`, or `docs/short-description`.
2. Make focused changes with tests where behavior changes.
3. Run the quality gate locally before pushing:

```bash
php artisan test
vendor/bin/pint --dirty
npm run build
```

4. Open a pull request describing **what** changed, **why**, and **how** you verified it. Link any related issues.

## Coding Standards

- **PHP:** PHP 8.3+, `declare(strict_types=1);`, PSR-12 via [Laravel Pint](https://laravel.com/docs/pint). Prefer final classes and typed properties/returns.
- **Livewire:** Use modern attributes (`#[Layout]`, `#[Title]`, `#[Url]`, `#[Validate]`) and `wire:navigate` for SPA-like transitions.
- **Styles:** Tailwind CSS v4 utilities and theme tokens; do not add a `tailwind.config.js`.
- **JavaScript:** Alpine for local UI state, Chart.js and Mapbox GL through Vite (never CDNs). Wrap map/chart containers in `wire:ignore` and re-init on `livewire:navigated`.
- **Data:** Keep derived metric math in `App\Support\TelemetryMetrics`; add migrations and indexes for new query paths.
- **Validation & security:** Validate all input, use named routes, escape dynamic Alpine payloads with `@js`, and never commit secrets.

## Tests

```bash
php artisan test          # full suite
php artisan test --compact
```

Tests run against in-memory SQLite and do not require built assets. Add coverage for new behavior in `tests/Feature`.

## Commit Messages

Use clear, imperative messages, e.g. `fix: guard empty NASA POWER responses`. Group related changes into one commit where practical.

## Pull Request Checklist

- [ ] Tests pass (`php artisan test`)
- [ ] Code style passes (`vendor/bin/pint --test`)
- [ ] Assets build (`npm run build`)
- [ ] No secrets or `.env` changes committed
- [ ] README/docs updated when behavior changes

By contributing, you agree that your contributions are licensed under the project's [MIT License](LICENSE).
