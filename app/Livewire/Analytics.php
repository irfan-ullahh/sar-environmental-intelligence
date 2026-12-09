<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\SatelliteScan;
use App\Models\TelemetryLog;
use App\Support\TelemetryMetrics;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Analytics & Historical Analysis')]
final class Analytics extends Component
{
    private const ALLOWED_PERIODS = ['7', '30', '90', '365'];

    #[Url]
    public string $period = '30';

    /** @var array<string, mixed> */
    public array $chartData = [];

    /** @var array<string, float|int> */
    public array $metrics = [];

    public function updatedPeriod(): void
    {
        $payload = $this->analyticsPayload();
        $this->chartData = $payload['chartData'];
        $this->metrics = $payload['metrics'];

        $this->dispatch(
            'analytics-period-updated',
            chartData: $this->chartData,
            metrics: $this->metrics,
        );
    }

    public function render(): View
    {
        $payload = $this->analyticsPayload();
        $this->chartData = $payload['chartData'];
        $this->metrics = $payload['metrics'];

        return view('livewire.analytics', $payload);
    }

    /**
     * @return array{chartData: array<string, mixed>, comparisonRows: array<int, array<string, mixed>>, days: int, metrics: array<string, float|int>, systemHealth: array<int, array<string, string>>}
     */
    private function analyticsPayload(): array
    {
        $days = in_array($this->period, self::ALLOWED_PERIODS, true) ? (int) $this->period : 30;
        $startDate = now()->subDays($days);
        $latestActivity = max(
            (string) SatelliteScan::query()->max('scanned_at'),
            (string) TelemetryLog::query()->max('recorded_at'),
        );
        $cacheKey = sprintf('analytics:%d:%s', $days, md5($latestActivity));

        return Cache::remember($cacheKey, now()->addSeconds(45), fn (): array => $this->buildPayload($days, $startDate));
    }

    /**
     * @return array{chartData: array<string, mixed>, comparisonRows: array<int, array<string, mixed>>, days: int, metrics: array<string, float|int>, systemHealth: array<int, array<string, string>>}
     */
    private function buildPayload(int $days, Carbon $startDate): array
    {
        $scans = SatelliteScan::query()
            ->where('scanned_at', '>=', $startDate)
            ->withCount('telemetryLogs')
            ->latest('scanned_at')
            ->get();

        $telemetryLogs = TelemetryLog::query()
            ->select(['id', 'satellite_scan_id', 'signal_intensity', 'moisture_index', 'recorded_at', 'metrics'])
            ->whereIn('satellite_scan_id', $scans->pluck('id'))
            ->where('recorded_at', '>=', $startDate)
            ->where(function ($query): void {
                $query->whereNotNull('metrics->temperature_c')
                    ->orWhereNotNull('metrics->precipitation_mm');
            })
            ->latest('recorded_at')
            ->get();

        $comparisonRows = $scans
            ->groupBy('region_name')
            ->map(fn (EloquentCollection $regionScans, string $region): array => [
                'region' => $region,
                'scans' => $regionScans->sum('telemetry_logs_count'),
                'alerts' => $regionScans->where('status', 'alert')->count(),
                'data_processed' => round($regionScans->sum(fn (SatelliteScan $scan): float => TelemetryMetrics::dataProcessed($scan)), 1),
            ])
            ->sortByDesc('alerts')
            ->take(5)
            ->values()
            ->all();

        $dailyMetrics = $telemetryLogs
            ->groupBy(fn (TelemetryLog $log): string => $log->recorded_at->toDateString())
            ->sortKeys();

        $chartData = [
            'labels' => $dailyMetrics->keys()
                ->map(fn (string $date): string => Carbon::parse($date)->format('M d'))
                ->values()
                ->all(),
            'flood_area' => $dailyMetrics
                ->map(fn (EloquentCollection $logs): float => TelemetryMetrics::deriveLayerMetrics($logs)['flood_area'])
                ->values()
                ->all(),
            'vegetation_loss' => $dailyMetrics
                ->map(fn (EloquentCollection $logs): float => TelemetryMetrics::deriveLayerMetrics($logs)['vegetation_loss'])
                ->values()
                ->all(),
            'soil_saturation' => $dailyMetrics
                ->map(fn (EloquentCollection $logs): float => TelemetryMetrics::deriveLayerMetrics($logs)['soil_saturation'])
                ->values()
                ->all(),
            'regions' => collect($comparisonRows)->pluck('region')->all(),
            'region_alerts' => collect($comparisonRows)->pluck('alerts')->all(),
            'region_scans' => collect($comparisonRows)->pluck('scans')->all(),
            'distribution_labels' => $scans->groupBy('scan_type')->keys()->map(
                fn (string $type): string => ucwords(str_replace('_', ' ', $type)),
            )->values()->all(),
            'distribution_values' => $scans->groupBy('scan_type')->map->count()->values()->all(),
        ];

        $totalDataProcessed = round($scans->sum(fn (SatelliteScan $scan): float => TelemetryMetrics::dataProcessed($scan)), 1);
        $healthyScansCount = $scans
            ->filter(fn (SatelliteScan $scan): bool => in_array($scan->status, ['active', 'monitoring'], true)
                && ! data_get($scan->metrics, 'error'))
            ->count();
        $averageUptime = round(($healthyScansCount / max(1, $scans->count())) * 100, 1);
        $latestTelemetry = $telemetryLogs->first();
        $signalValues = $telemetryLogs
            ->map(fn (TelemetryLog $log): float => TelemetryMetrics::resolvedSignal($log))
            ->values();
        $signalIntensity = $signalValues->isNotEmpty()
            ? sprintf('%.1f dB', (float) $signalValues->avg())
            : 'Awaiting data';

        $systemHealth = [
            ['label' => 'Ground Station Link', 'value' => $latestTelemetry !== null ? 'Stable' : 'Awaiting data', 'tone' => 'text-(--success)'],
            ['label' => 'Signal Intensity', 'value' => $signalIntensity, 'tone' => 'text-(--success)'],
            ['label' => 'Moisture Index', 'value' => $latestTelemetry !== null ? number_format((float) $latestTelemetry->moisture_index, 3) : 'Awaiting data', 'tone' => 'text-(--success)'],
            ['label' => 'Satellite Uptime', 'value' => $averageUptime.'%', 'tone' => 'text-(--success)'],
            ['label' => 'Telemetry Records', 'value' => number_format($telemetryLogs->count()), 'tone' => 'text-(--success)'],
        ];

        return [
            'chartData' => $chartData,
            'comparisonRows' => $comparisonRows,
            'days' => $days,
            'metrics' => [
                'total_data_processed' => $totalDataProcessed,
                'active_alerts' => $scans->where('status', 'alert')->count(),
                'uptime' => $averageUptime,
                'total_scans' => $scans->count(),
            ],
            'systemHealth' => $systemHealth,
        ];
    }
}
