<div align="center">

# 🛰️ Elite Vision

### L-Band SAR & NASA POWER Environmental Intelligence Platform

**Real-time satellite telemetry and environmental monitoring for flood, vegetation and soil across the globe.**

[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9?style=flat-square&logo=livewire&logoColor=white)](https://livewire.laravel.com)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Mapbox GL](https://img.shields.io/badge/Mapbox_GL-3-000000?style=flat-square&logo=mapbox&logoColor=white)](https://docs.mapbox.com/mapbox-gl-js)
[![License](https://img.shields.io/badge/License-MIT-3DA639?style=flat-square)](#-license)
[![CI](https://github.com/irfan-ullahh/sar-environmental-intelligence/actions/workflows/ci.yml/badge.svg)](https://github.com/irfan-ullahh/sar-environmental-intelligence/actions/workflows/ci.yml)

[![Stars](https://img.shields.io/github/stars/irfan-ullahh/sar-environmental-intelligence?style=flat-square&color=1f5f9f)](https://github.com/irfan-ullahh/sar-environmental-intelligence/stargazers)
[![Last commit](https://img.shields.io/github/last-commit/irfan-ullahh/sar-environmental-intelligence?style=flat-square&color=d64550)](https://github.com/irfan-ullahh/sar-environmental-intelligence/commits/main)

[▶️ Watch the 5-minute demo](https://youtu.be/5Fbz8SBzqU4) · [🐛 Report a bug](https://github.com/irfan-ullahh/sar-environmental-intelligence/issues) · [💡 Request a feature](https://github.com/irfan-ullahh/sar-environmental-intelligence/issues)

<img src="docs/dashboard.png" alt="Elite Vision executive telemetry dashboard" width="100%" />

</div>

---

## 📖 Overview

**Elite Vision** was built for the **[NASA Space Apps Challenge](https://www.spaceappschallenge.org/)**. It fuses **NISAR L-Band Synthetic Aperture Radar (SAR)** mission parameters with live **NASA POWER** meteorological and soil telemetry (`T2M`, `PRECTOTCORR`, `GWETTOP`, `RH2M`) to surface **flood inundation**, **vegetation cover change** and **soil saturation** across global regions.

Built on the modern **TALL stack** (Tailwind, Alpine, Laravel, Livewire), it delivers a server-rendered, SPA-like experience with real-time charts, an interactive Mapbox globe, and a physics-informed analytics engine — without a single line of custom API boilerplate.

> **Design goals:** strict types, clean architecture, low-latency queries, lazy-loaded heavy dependencies, and a production-ready deployment path.

## 📸 Screenshots

| Executive Dashboard | Interactive Global SAR Map |
| :---: | :---: |
| ![Dashboard](docs/dashboard.png) | ![Interactive map](docs/interactive-map.png) |

| SAR Data Layers | NISAR Satellite Feed |
| :---: | :---: |
| ![Data layers](docs/data-layers.png) | ![NISAR feed](docs/nisar-feed.png) |

<div align="center">
  <img src="docs/analytics.png" alt="Historical analytics and multi-region trends" width="100%" />
</div>

## ✨ Features

- **Executive Telemetry Dashboard** — live KPIs (Active Satellites, Global Alerts, Data Processed, System Uptime), a 3D Mapbox globe with marker status, a live threat feed, and 30-day telemetry trend charts. Polling is **renderless** so only the chart updates.
- **Interactive Global SAR Map** — full-screen Mapbox GL visualization with per-layer filtering, a scan-point inspection drawer, and **streamed CSV export**.
- **Dedicated SAR Data Layers** — specialized views for **Flood Mapping** (`HH / HV`), **Vegetation Change** (`VV / VH`) and **Soil Moisture** (`HH`) with regional breakdowns and historical curves.
- **NISAR Satellite Feed** — orbital pass schedules, ground-station downlink health, and physics-informed radar payload parameters (polarization, resolution, incidence angle, swath width).
- **Analytics & Historical Analysis** — multi-metric daily time-series, alert-volume rankings and per-region acquisition volumes, with a time-range selector.
- **Live NASA POWER Ingestion** — enter any latitude/longitude to fetch 30 days of real NASA POWER data, auto-classify the dominant environmental layer, and persist telemetry across the whole platform.
- **First-class UX** — dark/light theming persisted across `wire:navigate` transitions, responsive layouts, accessible controls and reduced-layout-shift charts.

## 🧱 Tech Stack

| Layer | Technology |
| --- | --- |
| **Backend** | Laravel 13 · PHP 8.3 (strict types) · Livewire 4 |
| **Database** | SQLite by default · MySQL/PostgreSQL supported |
| **Frontend** | Blade · Tailwind CSS 4 · Alpine.js |
| **Data visualization** | Chart.js 4 · Mapbox GL JS 3 |
| **Build tooling** | Vite 8 |
| **Data sources** | NASA POWER Daily API · NISAR L-Band SAR mission specs |
| **Quality** | PHPUnit 12 · Laravel Pint |

## 🏗️ Architecture

```mermaid
flowchart LR
    A[NASA POWER API] -->|30-day daily series| B[NasaPowerService]
    B --> C[UploadData / Ingestion]
    C --> D[(SQLite · MySQL)]
    D --> E[TelemetryMetrics<br/>shared formulas]
    E --> F[Livewire Components]
    F --> G[Blade + Alpine]
    G --> H[Chart.js]
    G --> I[Mapbox GL · lazy chunk]
    D -.->|cached scalar arrays| F
```

- **`App\Support\TelemetryMetrics`** is the single source of truth for derived metrics (flood area, vegetation loss, soil saturation, resolved signal), preventing duplicated or write-on-read logic.
- Heavy **Mapbox GL is loaded on demand** as its own Vite chunk, keeping the main bundle small (≈77 KB gzip).
- Region options and analytics payloads are **cached as scalar arrays** and invalidated on ingestion, avoiding PHP object unserialization.
- Hot query paths are covered by **indexes** on `scan_type`, `region_name`, `(scan_type, scanned_at)` and `(satellite_scan_id, recorded_at)`.

## 🚀 Getting Started

### Prerequisites

- **PHP** 8.3+ with required extensions (`pdo`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`)
- **Composer** 2.x
- **Node.js** 20+ and npm
- **SQLite** (bundled) or a MySQL/PostgreSQL server
- A free **[Mapbox](https://account.mapbox.com/access-tokens/)** public token (optional — maps degrade gracefully without it)

### Installation

```bash
git clone https://github.com/irfan-ullahh/sar-environmental-intelligence.git
cd sar-environmental-intelligence

composer install
npm install

cp .env.example .env
php artisan key:generate

php artisan migrate --seed

# Add your public Mapbox token to .env
# VITE_MAPBOX_TOKEN=pk.xxxxxxxxxxxxxxxxxxxxxxxx

npm run build
php artisan serve
```

Open **http://127.0.0.1:8000**.

> **Shortcut:** `composer setup` installs dependencies, creates `.env`, generates the key, runs migrations and builds assets. Then run `php artisan migrate --seed` to load the demo dataset.

> **No Mapbox token?** The app still runs; map panels are disabled with a console notice until `VITE_MAPBOX_TOKEN` is set.

### Environment Variables

| Variable | Description | Default |
| --- | --- | --- |
| `APP_NAME` | Application name shown in the UI and titles | `Elite Vision` |
| `APP_ENV` | Runtime environment (`local`, `production`) | `local` |
| `APP_URL` | Base application URL | `http://localhost:8000` |
| `DB_CONNECTION` | Database driver (`sqlite`, `mysql`, `pgsql`) | `sqlite` |
| `CACHE_STORE` | Cache driver (`database`, `redis`, `file`) | `database` |
| `VITE_MAPBOX_TOKEN` | Public Mapbox access token for interactive maps | — |

## 🗺️ Routes

| Method | URI | Name | Component |
| --- | --- | --- | --- |
| `GET` | `/` | `dashboard` | `Dashboard` |
| `GET` | `/analytics` | `analytics.index` | `Analytics` |
| `GET` | `/map` | `map.index` | `InteractiveMap` |
| `GET` | `/nisar-feed` | `nisar.index` | `NisarFeed` |
| `GET` | `/upload-data` | `upload.index` | `UploadData` |
| `GET` | `/layers/{layer}` | `layers.show` | `DataLayerDetail` |
| `GET` | `/team` | `team` | `Team` |

Supported data layers: `flood-mapping`, `vegetation-change`, `soil-moisture`.

## 🧪 Testing & Quality

```bash
php artisan test        # 28 tests, 122 assertions
vendor/bin/pint --dirty # code style
npm run build           # production asset build
```

The suite covers ingestion (including empty NASA responses), telemetry formulas, layer filtering, cache safety, CSV escaping and route rendering.

## 📦 Production Notes

```bash
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

- Set `APP_ENV=production`, `APP_DEBUG=false` and a real `APP_URL`.
- Point `DB_CONNECTION`/`CACHE_STORE` at managed services (MySQL/PostgreSQL + Redis) and run `php artisan migrate --force`.
- Keep `VITE_MAPBOX_TOKEN` public-only (a restricted public token); never commit secrets.
- Serve `public/` as the web root and enable HTTPS.

## 📁 Project Structure

```
app/
├── Livewire/        # Page components (Dashboard, Map, Analytics, …)
├── Models/          # Eloquent models & relations
├── Services/        # NASA POWER API client
└── Support/         # Shared telemetry formulas
database/
├── factories/       # Model factories
├── migrations/      # Schema + query indexes
└── seeders/         # Demo dataset
resources/
├── css/             # Tailwind v4 theme tokens
├── js/              # Charts, maps, theme, sidebar
└── views/           # Blade + Livewire templates
routes/web.php       # Named routes
docs/                # Screenshots
tests/Feature/       # Livewire & HTTP tests
```

## 👥 Team

**Irfan Ullah Amin** — Team Lead & Full Stack Developer
[GitHub](https://github.com/irfan-ullahh) · [LinkedIn](https://www.linkedin.com/in/irfan-ullahh/)

## 🤝 Contributing & Security

Contributions are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md) for the local workflow, coding standards and PR checklist. For security issues, please follow [SECURITY.md](SECURITY.md) and report privately rather than opening a public issue.

## 🙏 Acknowledgements

- [NASA Space Apps Challenge](https://www.spaceappschallenge.org/) — challenge and inspiration
- [NASA POWER](https://power.larc.nasa.gov/) — meteorological and soil telemetry
- [NISAR](https://nisar.jpl.nasa.gov/) — L-Band SAR mission specifications
- [Laravel](https://laravel.com), [Livewire](https://livewire.laravel.com), [Tailwind CSS](https://tailwindcss.com), [Mapbox](https://www.mapbox.com) and [Chart.js](https://www.chartjs.org) — the open-source stack that made this possible

## 📄 License

Released under the [MIT License](LICENSE).

---

<div align="center">

**Built with 🛰️ + ❤️ for the NASA Space Apps Challenge**

</div>
