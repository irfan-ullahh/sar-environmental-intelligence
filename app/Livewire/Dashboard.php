<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\SatelliteScan;
use App\Models\TelemetryLog;
use App\Support\TelemetryMetrics;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dashboard')]
final class Dashboard extends Component
{
    #[Url]
    public bool $flood_mapping = true;

    #[Url]
    public bool $vegetation_changing = true;

    #[Url]
    public bool $soil_moisture = true;

    #[Url(as: 'sidebar')]
    public string $sidebarFilter = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['flood_mapping', 'vegetation_changing', 'soil_moisture'], true)) {
            $this->dispatchLayerVisibility();
        }

        if ($property === 'sidebarFilter') {
            $this->dispatch('sidebar-filter-updated', filter: $this->sidebarFilter);
        }
    }

    #[Renderless]
    public function refreshTelemetry(): void
    {
        $this->dispatch('telemetry-updated', payload: $this->telemetryPayload());
    }

    public function render(): View
    {
        $scans = SatelliteScan::query()
            ->withCount('telemetryLogs')
            ->with('latestTelemetryLog')
            ->latest('scanned_at')
            ->get();

        $activeScans = $scans->where('status', 'active')->values();
        $healthyScans = $scans->filter(
            fn (SatelliteScan $scan): bool => in_array($scan->status, ['active', 'monitoring'], true)
                && data_get($scan->metrics, 'error') === null,
        );

        $dashboardMetrics = [
            'active_satellites' => $activeScans->count(),
            'global_alerts' => $scans->where('status', 'alert')->count(),
            'data_processed_tb' => round($scans->sum(fn (SatelliteScan $scan): float => TelemetryMetrics::dataProcessed($scan)), 1),
            'system_uptime' => $scans->isEmpty()
                ? 0.0
                : round(($healthyScans->count() / $scans->count()) * 100, 1),
        ];

        $mapScans = $activeScans->map(function (SatelliteScan $scan): array {
            $telemetry = $scan->latestTelemetryLog;

            return [
                'region_name' => $scan->region_name,
                'scan_type' => $scan->scan_type,
                'status' => $scan->status,
                'latitude' => $scan->latitude,
                'longitude' => $scan->longitude,
                'signal_intensity_db' => $this->signalForScan($scan, $telemetry),
                'moisture_index' => $this->telemetryValue($scan, $telemetry, 'moisture_index'),
                'temperature_c' => $this->telemetryValue($scan, $telemetry, 'temperature_c'),
                'precipitation_mm' => $this->telemetryValue($scan, $telemetry, 'precipitation_mm'),
            ];
        })->values()->all();

        $alertScans = $scans->filter(fn (SatelliteScan $scan): bool => $scan->status === 'alert');
        $elevatedScans = $scans
            ->reject(fn (SatelliteScan $scan): bool => $scan->status === 'alert')
            ->filter(function (SatelliteScan $scan): bool {
                $telemetry = $scan->latestTelemetryLog;

                return (float) $this->telemetryValue($scan, $telemetry, 'moisture_index') >= 0.65
                    || (float) $this->telemetryValue($scan, $telemetry, 'precipitation_mm') >= 5.0;
            });
        $activeSyncScans = $scans
            ->where('status', 'active')
            ->reject(fn (SatelliteScan $scan): bool => $alertScans->contains('id', $scan->id)
                || $elevatedScans->contains('id', $scan->id));

        $threatFeed = $alertScans
            ->concat($elevatedScans)
            ->concat($activeSyncScans)
            ->take(4)
            ->map(function (SatelliteScan $scan): array {
                $telemetry = $scan->latestTelemetryLog;
                $isElevated = (float) $this->telemetryValue($scan, $telemetry, 'moisture_index') >= 0.65
                    || (float) $this->telemetryValue($scan, $telemetry, 'precipitation_mm') >= 5.0;

                return [
                    'tone' => $scan->status === 'alert' ? 'text-red-500' : ($isElevated ? 'text-amber-400' : 'text-emerald-400'),
                    'text' => $scan->status === 'alert'
                        ? sprintf('Alert: %s (%s)', $scan->region_name, str_replace('_', ' ', $scan->scan_type))
                        : ($isElevated
                            ? sprintf('Elevated telemetry: %s (%s)', $scan->region_name, str_replace('_', ' ', $scan->scan_type))
                            : sprintf('Active sync: %s (%s)', $scan->region_name, str_replace('_', ' ', $scan->scan_type))),
                ];
            })
            ->values()
            ->all();

        $telemetryRows = $scans
            ->unique('region_name')
            ->take(6)
            ->map(function (SatelliteScan $scan): array {
                $telemetry = $scan->latestTelemetryLog;
                $signal = $this->signalForScan($scan, $telemetry);
                $moisture = $this->telemetryValue($scan, $telemetry, 'moisture_index');
                $temperature = $this->telemetryValue($scan, $telemetry, 'temperature_c');

                return [
                    'label' => $scan->region_name,
                    'value' => sprintf('%.1f dB', $signal),
                    'detail' => sprintf(
                        'Moisture %s · Temp %s',
                        is_numeric($moisture) ? number_format((float) $moisture, 3) : 'No data',
                        is_numeric($temperature) ? number_format((float) $temperature, 1).' °C' : 'N/A',
                    ),
                    'tone' => $signal >= 70 ? 'text-(--success)' : 'text-(--warning)',
                ];
            })
            ->values()
            ->all();

        return view('livewire.dashboard', [
            'dashboardMetrics' => $dashboardMetrics,
            'mapScans' => $mapScans,
            'telemetryPayload' => $this->telemetryPayload(),
            'telemetryRows' => $telemetryRows,
            'threatFeed' => $threatFeed,
        ]);
    }

    private function telemetryPayload(): array
    {
        $criticalLog = TelemetryLog::query()
            ->with('satelliteScan:id,region_name')
            ->latest('recorded_at')
            ->limit(12)
            ->get()
            ->first(
                fn (TelemetryLog $log): bool => TelemetryMetrics::resolvedSignal($log) < TelemetryMetrics::CRITICAL_SIGNAL_INTENSITY
                    || $log->moisture_index > TelemetryMetrics::CRITICAL_MOISTURE_INDEX,
            );

        return array_merge($this->globalMetricsPayload(), [
            'critical' => $criticalLog !== null,
            'alert_message' => $criticalLog === null
                ? ''
                : sprintf(
                    'Critical telemetry threshold reported for %s.',
                    $criticalLog->satelliteScan?->region_name ?? 'an unknown region',
                ),
        ]);
    }

    /**
     * @return array{labels: array<int, string>, signal_intensity: array<int, float>, moisture_index: array<int, float>, critical_threshold: array<int, float>}
     */
    private function globalMetricsPayload(): array
    {
        $dailyTelemetry = TelemetryLog::query()
            ->select(['signal_intensity', 'moisture_index', 'recorded_at'])
            ->where('recorded_at', '>=', now()->subDays(30))
            ->where(function ($query): void {
                $query->whereNotNull('metrics->temperature_c')
                    ->orWhereNotNull('metrics->precipitation_mm');
            })
            ->get()
            ->groupBy(fn (TelemetryLog $log): string => $log->recorded_at->toDateString())
            ->sortKeys();

        return [
            'labels' => $dailyTelemetry->keys()->map(
                fn (string $date): string => Carbon::parse($date)->format('M d'),
            )->values()->all(),
            'signal_intensity' => $dailyTelemetry->map(
                fn (Collection $dayLogs): float => round((float) $dayLogs
                    ->map(fn (TelemetryLog $log): float => TelemetryMetrics::resolvedSignal($log))
                    ->avg(), 1),
            )->values()->all(),
            'moisture_index' => $dailyTelemetry->map(
                fn (Collection $dayLogs): float => round((float) $dayLogs->avg('moisture_index') * 100, 1),
            )->values()->all(),
            'critical_threshold' => array_fill(0, $dailyTelemetry->count(), TelemetryMetrics::CRITICAL_SIGNAL_INTENSITY),
        ];
    }

    private function telemetryValue(SatelliteScan $scan, ?TelemetryLog $telemetry, string $key): mixed
    {
        return match ($key) {
            'moisture_index' => $telemetry?->moisture_index ?? data_get($scan->metrics, $key),
            default => data_get($telemetry?->metrics, $key) ?? data_get($scan->metrics, $key),
        };
    }

    private function signalForScan(SatelliteScan $scan, ?TelemetryLog $telemetry): float
    {
        if ($telemetry !== null) {
            return TelemetryMetrics::resolvedSignal($telemetry);
        }

        $storedSignal = data_get($scan->metrics, 'signal_intensity_db');
        $moisture = (float) data_get($scan->metrics, 'moisture_index', 0);

        return $storedSignal !== null && (float) $storedSignal !== 88.5
            ? (float) $storedSignal
            : TelemetryMetrics::signal(88.5, $moisture);
    }

    private function dispatchLayerVisibility(): void
    {
        $this->dispatch(
            'dashboard-layers-updated',
            floodMapping: $this->flood_mapping,
            vegetationChanging: $this->vegetation_changing,
            soilMoisture: $this->soil_moisture,
        );
    }
}
