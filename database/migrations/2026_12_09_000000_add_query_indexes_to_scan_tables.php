<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('satellite_scans', function (Blueprint $table): void {
            $table->index('scan_type');
            $table->index('region_name');
            $table->index(['scan_type', 'scanned_at']);
        });

        Schema::table('telemetry_logs', function (Blueprint $table): void {
            $table->index(['satellite_scan_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('telemetry_logs', function (Blueprint $table): void {
            $table->dropIndex(['satellite_scan_id', 'recorded_at']);
        });

        Schema::table('satellite_scans', function (Blueprint $table): void {
            $table->dropIndex(['scan_type', 'scanned_at']);
            $table->dropIndex(['region_name']);
            $table->dropIndex(['scan_type']);
        });
    }
};
