<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SatelliteScan;
use App\Models\TelemetryLog;

/**
 * Pure telemetry calculations shared by every dashboard, layer and feed.
 *
 * Keeping these formulas in one place prevents the same metric from being
 * computed differently across Livewire components while avoiding the
 * write-on-read behaviour the previous per-component copies relied on.
 */
final class TelemetryMetrics
{
    public const CRITICAL_SIGNAL_INTENSITY = 50.0;

    public const CRITICAL_MOISTURE_INDEX = 0.85;

    /**
     * Resolve a radar signal, deriving a plausible value when NASA reports
     * the historical placeholder (88.5) instead of a real measurement.
     */
    public static function signal(float $signal, float $moistureIndex): float
    {
        if ($signal !== 88.5) {
            return $signal;
        }

        return round(82.0 + (max(0.0, min(1.0, $moistureIndex)) * 9.5), 1);
    }

    public static function resolvedSignal(TelemetryLog $log): float
    {
        return self::signal((float) $log->signal_intensity, (float) $log->moisture_index);
    }

    /**
     * Data volume for a scan, falling back to a per-record estimate.
     */
    public static function dataProcessed(SatelliteScan $scan): float
    {
        return (float) (data_get($scan->metrics, 'data_processed_tb')
            ?: round($scan->telemetry_logs_count * 42.5, 1));
    }

    /**
     * @param  iterable<int, TelemetryLog>  $telemetryLogs
     * @return array{flood_area: float, vegetation_loss: float, soil_saturation: float}
     */
    public static function deriveLayerMetrics(iterable $telemetryLogs): array
    {
        $moistureValues = [];
        $precipitationValues = [];
        $temperatureValues = [];

        foreach ($telemetryLogs as $log) {
            if (is_numeric($log->moisture_index)) {
                $moistureValues[] = (float) $log->moisture_index;
            }

            $precipitation = data_get($log->metrics, 'precipitation_mm');

            if (is_numeric($precipitation)) {
                $precipitationValues[] = (float) $precipitation;
            }

            $temperature = data_get($log->metrics, 'temperature_c');

            if (is_numeric($temperature)) {
                $temperatureValues[] = (float) $temperature;
            }
        }

        return self::deriveFromAverages(
            self::average($moistureValues),
            self::average($precipitationValues),
            $precipitationValues === [] ? 0.0 : max($precipitationValues),
            self::average($temperatureValues),
        );
    }

    /**
     * @return array{flood_area: float, vegetation_loss: float, soil_saturation: float}
     */
    public static function deriveFromAverages(
        float $averageMoisture,
        float $averagePrecipitation,
        float $maximumPrecipitation,
        float $averageTemperature,
    ): array {
        return [
            'flood_area' => round(max(0, ($averageMoisture * 420) + ($maximumPrecipitation * 18.5)), 1),
            'vegetation_loss' => round(max(0, min(100, (1 - $averageMoisture) * 35 + max(0, ($averageTemperature - 20) * 1.4))), 1),
            'soil_saturation' => round(min(100, $averageMoisture * 100), 1),
        ];
    }

    /**
     * @param  array<int, float>  $values
     */
    private static function average(array $values): float
    {
        return $values === [] ? 0.0 : array_sum($values) / count($values);
    }
}
