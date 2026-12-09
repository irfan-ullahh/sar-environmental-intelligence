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
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('components.layouts.app')]
#[Title('Interactive Map')]
final class InteractiveMap extends Component
{
    #[Url]
    public bool $flood_mapping = true;

    #[Url]
    public bool $vegetation_changing = true;

    #[Url]
    public bool $soil_moisture = true;

    #[Url]
    public string $region = 'all';

    public ?SatelliteScan $selectedScan = null;

    public bool $isDrawerOpen = false;

    public function selectScanPoint(int $scanId): void
    {
        $scan = SatelliteScan::query()
            ->with(['latestTelemetryLog'])
            ->find($scanId);

        if ($scan !== null) {
            $telemetry = TelemetryLog::query()
                ->where('satellite_scan_id', $scan->id)
                ->latest('recorded_at')
                ->limit(90)
                ->get();

            $scan->metrics = $this->mergedScanMetrics($scan, $telemetry);
        }

        $this->selectedScan = $scan;
        $this->isDrawerOpen = $this->selectedScan !== null;
    }

    public function closeScan(): void
    {
        $this->isDrawerOpen = false;
        $this->selectedScan = null;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['flood_mapping', 'vegetation_changing', 'soil_moisture', 'region'], true)) {
            $this->dispatchMapUpdate();
        }
    }

    public function downloadReport(): StreamedResponse
    {
        $scans = $this->scans();
        $telemetryByScan = $this->telemetryByScan($scans);
        $filename = 'elite-vision-interactive-map-report-'.now()->format('Y-m-d_H-i-s').'.csv';

        return response()->streamDownload(function () use ($scans, $telemetryByScan): void {
            $file = fopen('php://output', 'w');

            if ($file === false) {
                throw new \RuntimeException('The interactive map report could not be opened.');
            }

            fputcsv($file, [
                'Region',
                'Status',
                'Scan Count',
                'Last Updated',
                'Latitude',
                'Longitude',
                'Telemetry Records',
                'Average Signal (dB)',
                'Average Moisture Index',
            ]);

            foreach ($scans as $scan) {
                $scanTelemetry = $telemetryByScan->get($scan->id, collect());
                $scanCount = $scans->where('region_name', $scan->region_name)->count();

                fputcsv($file, [
                    $scan->region_name,
                    $scan->status,
                    $scanCount,
                    $scan->scanned_at?->toDateTimeString(),
                    $scan->latitude,
                    $scan->longitude,
                    $scanTelemetry->count(),
                    $scanTelemetry->isNotEmpty()
                        ? round((float) $scanTelemetry->map(fn (TelemetryLog $log): float => TelemetryMetrics::resolvedSignal($log))->avg(), 2)
                        : 'N/A',
                    $scanTelemetry->isNotEmpty() ? round((float) $scanTelemetry->avg('moisture_index'), 4) : 'N/A',
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function render(): View
    {
        $scans = $this->scans();
        $telemetryByScan = $this->telemetryByScan($scans);

        $mapData = [
            'scans' => $scans->map(function (SatelliteScan $scan) use ($telemetryByScan): array {
                $metrics = $this->mergedScanMetrics($scan, $telemetryByScan->get($scan->id, new Collection));

                return [
                    'id' => $scan->id,
                    'region_name' => $scan->region_name,
                    'scan_type' => $scan->scan_type,
                    'status' => $scan->status,
                    'latitude' => $scan->latitude,
                    'longitude' => $scan->longitude,
                    'signal_intensity_db' => data_get($metrics, 'signal_intensity_db'),
                    'moisture_index' => data_get($metrics, 'moisture_index'),
                    'temperature_c' => data_get($metrics, 'temperature_c'),
                    'precipitation_mm' => data_get($metrics, 'precipitation_mm'),
                    'flood_area' => data_get($metrics, 'flood_area'),
                    'vegetation_loss' => data_get($metrics, 'vegetation_loss'),
                    'soil_saturation' => data_get($metrics, 'soil_saturation'),
                    'source' => data_get($metrics, 'source'),
                ];
            })->values()->all(),
            'radar' => $this->buildRadarData($telemetryByScan->flatten(1)),
        ];

        return view('livewire.interactive-map', [
            'mapData' => $mapData,
            'regions' => $this->regionOptions(),
            'visibleScanCount' => $scans->count(),
        ]);
    }

    /**
     * @return SupportCollection<int, string>
     */
    private function regionOptions(): SupportCollection
    {
        $key = 'interactive-map:regions';
        $regions = Cache::remember(
            $key,
            now()->addMinutes(5),
            fn (): array => $this->regionNames(),
        );

        // Cache is configured with serializable_classes=false, so only store
        // scalar arrays. Recover gracefully from any legacy object payloads.
        if (! is_array($regions)) {
            Cache::forget($key);
            $regions = $this->regionNames();
        }

        return collect($regions)
            ->map(fn (mixed $region): string => (string) $region)
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private function regionNames(): array
    {
        return SatelliteScan::query()
            ->distinct()
            ->orderBy('region_name')
            ->pluck('region_name')
            ->all();
    }

    private function scans(): Collection
    {
        return SatelliteScan::query()
            ->select(['id', 'region_name', 'scan_type', 'status', 'latitude', 'longitude', 'metrics', 'scanned_at'])
            ->when($this->region !== 'all', fn ($query) => $query->where('region_name', $this->region))
            ->latest('scanned_at')
            ->get();
    }

    /**
     * @return SupportCollection<int, Collection<int, TelemetryLog>>
     */
    private function telemetryByScan(Collection $scans): SupportCollection
    {
        $scanIds = $scans->pluck('id');

        if ($scanIds->isEmpty()) {
            return collect();
        }

        return TelemetryLog::query()
            ->select(['id', 'satellite_scan_id', 'signal_intensity', 'moisture_index', 'recorded_at', 'metrics'])
            ->whereIn('satellite_scan_id', $scanIds)
            ->latest('recorded_at')
            ->get()
            ->groupBy('satellite_scan_id');
    }

    private function dispatchMapUpdate(): void
    {
        $scans = $this->scans();
        $telemetry = $this->telemetryByScan($scans)->flatten(1);

        $this->dispatch(
            'interactive-map-updated',
            floodMapping: $this->flood_mapping,
            vegetationChanging: $this->vegetation_changing,
            soilMoisture: $this->soil_moisture,
            region: $this->region,
            radar: $this->buildRadarData($telemetry),
        );
    }

    /**
     * @param  iterable<int, TelemetryLog>  $telemetry
     * @return array{labels: array<int, string>, signal_intensity: array<int, float>, moisture_index: array<int, float>}
     */
    private function buildRadarData(iterable $telemetry): array
    {
        $collection = $telemetry instanceof SupportCollection ? $telemetry : collect($telemetry);

        $dailyTelemetry = $collection
            ->groupBy(fn (TelemetryLog $log): string => $log->recorded_at->toDateString())
            ->sortKeys()
            ->take(-7);

        return [
            'labels' => $dailyTelemetry->keys()->map(
                fn (string $date): string => Carbon::parse($date)->format('M d'),
            )->values()->all(),
            'signal_intensity' => $dailyTelemetry->map(
                fn (SupportCollection $dayLogs): float => round((float) $dayLogs
                    ->map(fn (TelemetryLog $log): float => TelemetryMetrics::resolvedSignal($log))
                    ->avg(), 1),
            )->values()->all(),
            'moisture_index' => $dailyTelemetry->map(
                fn (SupportCollection $dayLogs): float => round((float) $dayLogs->avg('moisture_index') * 100, 1),
            )->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, TelemetryLog>  $telemetry
     * @return array<string, mixed>
     */
    private function mergedScanMetrics(SatelliteScan $scan, Collection $telemetry): array
    {
        $metrics = is_array($scan->metrics) ? $scan->metrics : [];
        $latest = $telemetry->first();

        foreach (['moisture_index', 'temperature_c', 'precipitation_mm'] as $key) {
            $value = $key === 'moisture_index'
                ? $latest?->moisture_index
                : data_get($latest?->metrics, $key);

            if ($value !== null) {
                $metrics[$key] = $value;
            }
        }

        if ($latest !== null) {
            $metrics['signal_intensity_db'] = TelemetryMetrics::resolvedSignal($latest);
            $metrics['source'] = data_get($latest->metrics, 'source')
                ?? data_get($metrics, 'source');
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
}
