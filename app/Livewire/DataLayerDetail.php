<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\SatelliteScan;
use App\Models\TelemetryLog;
use App\Support\TelemetryMetrics;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('SAR Data Layer')]
final class DataLayerDetail extends Component
{
    private const ALLOWED_PERIODS = ['7', '30', '90', '365'];

    #[Url]
    public string $layer = 'flood-mapping';

    #[Url]
    public string $period = '30';

    #[Url]
    public string $region = 'all';

    public function mount(string $layer): void
    {
        if (! array_key_exists($layer, self::layerDefinitions())) {
            abort(404);
        }

        $this->layer = $layer;
    }

    public function render(): View
    {
        $definition = self::layerDefinitions()[$this->layer];
        $days = in_array($this->period, self::ALLOWED_PERIODS, true) ? (int) $this->period : 30;
        $scans = $this->scans($definition['scan_type'], $days);
        $telemetryLogs = $this->telemetryLogs($scans, $days);
        $logsByScan = $telemetryLogs->groupBy('satellite_scan_id');

        $regionalRows = $this->regionalRows($scans, $logsByScan, $definition['metric_key']);
        $trendData = $this->trendData($telemetryLogs, $definition['metric_key'], $days);
        $nasaPower = $this->latestNasaPowerSnapshot($scans, $telemetryLogs);

        return view('livewire.data-layer-detail', [
            'definition' => $definition,
            'days' => $days,
            'regions' => $this->regionOptions($definition['scan_type']),
            'regionalRows' => $regionalRows,
            'alerts' => $scans->where('status', 'alert')->take(5),
            'metrics' => $this->metrics($scans, $telemetryLogs, $definition['metric_key']),
            'nasaPower' => $nasaPower,
            'chartData' => [
                'labels' => $trendData['labels'],
                'values' => $trendData['values'],
                'metric_label' => $definition['metric_label'],
                'accent' => $definition['accent'],
            ],
            'mapScans' => $scans->map(function (SatelliteScan $scan) use ($definition, $logsByScan): array {
                $scanTelemetry = $logsByScan->get($scan->id, new Collection);
                $metrics = $this->mergedMetrics($scan, $scanTelemetry);

                return [
                    'id' => $scan->id,
                    'region_name' => $scan->region_name,
                    'scan_type' => $scan->scan_type,
                    'latitude' => $scan->latitude,
                    'longitude' => $scan->longitude,
                    'status' => $scan->status,
                    'temperature_c' => data_get($metrics, 'temperature_c'),
                    'moisture_index' => data_get($metrics, 'moisture_index'),
                    'precipitation_mm' => data_get($metrics, 'precipitation_mm'),
                    'signal_intensity_db' => data_get($metrics, 'signal_intensity_db'),
                    'metric_value' => data_get($metrics, $definition['metric_key']),
                    'metric_unit' => $definition['unit'],
                ];
            })->values()->all(),
        ]);
    }

    /**
     * @return SupportCollection<int, string>
     */
    private function regionOptions(string $scanType): SupportCollection
    {
        $key = "layer-regions:{$scanType}";
        $regions = Cache::remember(
            $key,
            now()->addMinutes(5),
            fn (): array => $this->regionNames($scanType),
        );

        // Cache is configured with serializable_classes=false, so only store
        // scalar arrays. Recover gracefully from any legacy object payloads.
        if (! is_array($regions)) {
            Cache::forget($key);
            $regions = $this->regionNames($scanType);
        }

        return collect($regions)
            ->map(fn (mixed $region): string => (string) $region)
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private function regionNames(string $scanType): array
    {
        return SatelliteScan::query()
            ->where('scan_type', $scanType)
            ->distinct()
            ->orderBy('region_name')
            ->pluck('region_name')
            ->all();
    }

    private function scans(string $scanType, int $days): Collection
    {
        $query = SatelliteScan::query()
            ->select(['id', 'region_name', 'scan_type', 'latitude', 'longitude', 'metrics', 'status', 'scanned_at'])
            ->where('scan_type', $scanType)
            ->withCount('telemetryLogs')
            ->when($this->region !== 'all', fn ($query) => $query->where('region_name', $this->region));

        $scans = (clone $query)
            ->where('scanned_at', '>=', now()->subDays($days))
            ->latest('scanned_at')
            ->get();

        if ($scans->isNotEmpty()) {
            return $scans;
        }

        return $query->latest('scanned_at')->get();
    }

    private function telemetryLogs(Collection $scans, int $days): Collection
    {
        $scanIds = $scans->pluck('id');

        if ($scanIds->isEmpty()) {
            return new Collection;
        }

        $baseQuery = TelemetryLog::query()
            ->select(['id', 'satellite_scan_id', 'signal_intensity', 'moisture_index', 'recorded_at', 'metrics'])
            ->whereIn('satellite_scan_id', $scanIds)
            ->latest('recorded_at');

        $logs = (clone $baseQuery)
            ->where('recorded_at', '>=', now()->subDays($days))
            ->get();

        if ($logs->isNotEmpty()) {
            return $logs;
        }

        return (clone $baseQuery)->get();
    }

    /**
     * @return array{primary: float, alerts: int, regions: int, signal: float|null, scans: int, acquisitions: int}
     */
    private function metrics(Collection $scans, Collection $telemetryLogs, string $metricKey): array
    {
        $logsByScan = $telemetryLogs->groupBy('satellite_scan_id');

        return [
            'primary' => round($scans->sum(fn (SatelliteScan $scan): float => (float) data_get(
                $this->mergedMetrics($scan, $logsByScan->get($scan->id, new Collection)),
                $metricKey,
                0,
            )), 1),
            'alerts' => $scans->where('status', 'alert')->count(),
            'regions' => $scans->pluck('region_name')->unique()->count(),
            'signal' => $telemetryLogs->isNotEmpty()
                ? round((float) $telemetryLogs->map(fn (TelemetryLog $log): float => TelemetryMetrics::resolvedSignal($log))->avg(), 1)
                : null,
            'scans' => $scans->count(),
            'acquisitions' => $scans->sum(fn (SatelliteScan $scan): int => max(1, (int) $scan->telemetry_logs_count)),
        ];
    }

    /**
     * @param  SupportCollection<int, Collection<int, TelemetryLog>>  $logsByScan
     * @return array<int, array{region: string, acquisitions: int, alerts: int, metric: float, signal: float|null}>
     */
    private function regionalRows(Collection $scans, SupportCollection $logsByScan, string $metricKey): array
    {
        return $scans->groupBy('region_name')
            ->map(function (Collection $regionScans, string $region) use ($logsByScan, $metricKey): array {
                $signals = $regionScans
                    ->flatMap(fn (SatelliteScan $scan): SupportCollection => $logsByScan
                        ->get($scan->id, new Collection)
                        ->map(fn (TelemetryLog $log): float => TelemetryMetrics::resolvedSignal($log)))
                    ->filter(fn (float $signal): bool => $signal > 0);

                return [
                    'region' => $region,
                    'acquisitions' => $regionScans->sum(
                        fn (SatelliteScan $scan): int => max(1, (int) $scan->telemetry_logs_count),
                    ),
                    'alerts' => $regionScans->where('status', 'alert')->count(),
                    'metric' => round($regionScans->sum(
                        fn (SatelliteScan $scan): float => (float) data_get(
                            $this->mergedMetrics($scan, $logsByScan->get($scan->id, new Collection)),
                            $metricKey,
                            0,
                        ),
                    ), 1),
                    'signal' => $signals->isNotEmpty() ? round((float) $signals->avg(), 1) : null,
                ];
            })
            ->sortByDesc('metric')
            ->values()
            ->all();
    }

    /**
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    private function trendData(Collection $telemetryLogs, string $metricKey, int $days): array
    {
        $dailyLogs = $telemetryLogs
            ->groupBy(fn (TelemetryLog $log): string => $log->recorded_at->toDateString())
            ->sortKeys()
            ->take(-$days);

        return [
            'labels' => $dailyLogs->keys()
                ->map(fn (string $date): string => Carbon::parse($date)->format('M d'))
                ->values()
                ->all(),
            'values' => $dailyLogs
                ->map(fn (Collection $logs): float => TelemetryMetrics::deriveLayerMetrics($logs)[$metricKey])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function latestNasaPowerSnapshot(Collection $scans, Collection $telemetryLogs): ?array
    {
        $nasaPower = $scans
            ->map(fn (SatelliteScan $scan): mixed => data_get($scan->metrics, 'nasa_power'))
            ->filter(fn (mixed $data): bool => is_array($data))
            ->sortByDesc(fn (array $data): string => (string) ($data['observation_date'] ?? ''))
            ->first();

        if (is_array($nasaPower)) {
            return $nasaPower;
        }

        $latestTelemetry = $telemetryLogs->first(
            fn (TelemetryLog $log): bool => data_get($log->metrics, 'source') !== null
                || is_numeric(data_get($log->metrics, 'temperature_c'))
                || is_numeric(data_get($log->metrics, 'precipitation_mm')),
        );

        if ($latestTelemetry === null) {
            return null;
        }

        return [
            'source' => data_get($latestTelemetry->metrics, 'source'),
            'observation_date' => $latestTelemetry->recorded_at?->toDateString(),
            'soil_temperature_c' => data_get($latestTelemetry->metrics, 'temperature_c'),
            'precipitation_mm' => data_get($latestTelemetry->metrics, 'precipitation_mm'),
            'moisture_index' => $latestTelemetry->moisture_index,
        ];
    }

    /**
     * @param  Collection<int, TelemetryLog>  $telemetry
     * @return array<string, mixed>
     */
    private function mergedMetrics(SatelliteScan $scan, Collection $telemetry): array
    {
        $metrics = is_array($scan->metrics) ? $scan->metrics : [];
        $latest = $telemetry->sortByDesc('recorded_at')->first();

        if ($latest !== null) {
            $metrics['signal_intensity_db'] = TelemetryMetrics::resolvedSignal($latest);
            $metrics['moisture_index'] = $latest->moisture_index;

            $temperature = data_get($latest->metrics, 'temperature_c');

            if (is_numeric($temperature)) {
                $metrics['temperature_c'] = (float) $temperature;
            }

            $precipitation = data_get($latest->metrics, 'precipitation_mm');

            if (is_numeric($precipitation)) {
                $metrics['precipitation_mm'] = (float) $precipitation;
            }

            $metrics['source'] = data_get($latest->metrics, 'source') ?? data_get($metrics, 'source');
        }

        if ($latest === null && (float) data_get($metrics, 'signal_intensity_db') === 88.5) {
            unset($metrics['signal_intensity_db']);
        }

        foreach (TelemetryMetrics::deriveLayerMetrics($telemetry) as $key => $value) {
            if (! array_key_exists($key, $metrics) || $metrics[$key] === null) {
                $metrics[$key] = $value;
            }
        }

        return $metrics;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function layerDefinitions(): array
    {
        return [
            'flood-mapping' => [
                'title' => 'Flood Mapping',
                'scan_type' => 'flood_mapping',
                'metric_key' => 'flood_area',
                'metric_label' => 'Flooded Area',
                'unit' => 'km²',
                'accent' => '#2f8ed8',
                'description' => 'Monitor active inundation zones and surface-water expansion from SAR acquisitions.',
            ],
            'vegetation-change' => [
                'title' => 'Vegetation Change',
                'scan_type' => 'vegetation_changing',
                'metric_key' => 'vegetation_loss',
                'metric_label' => 'Vegetation Loss',
                'unit' => '%',
                'accent' => '#2da66a',
                'description' => 'Track vegetation loss signals and regional change detected through radar observations.',
            ],
            'soil-moisture' => [
                'title' => 'Soil Moisture',
                'scan_type' => 'soil_moisture',
                'metric_key' => 'soil_saturation',
                'metric_label' => 'Soil Saturation',
                'unit' => '%',
                'accent' => '#d97706',
                'description' => 'Compare soil saturation, telemetry signal quality, and regional moisture conditions.',
            ],
        ];
    }
}
