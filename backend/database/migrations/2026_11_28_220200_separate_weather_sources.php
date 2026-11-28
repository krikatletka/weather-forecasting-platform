<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('weather_logs', function (Blueprint $table) {
            $table->dropUnique('weather_logs_city_recorded_unique');
            $table->unique(['city_id','recorded_at','data_source'], 'weather_logs_city_time_source_unique');
        });
    }
    public function down(): void {
        // Rollback intentionally fails if multiple sources share a timestamp; never delete records silently.
        Schema::table('weather_logs', function (Blueprint $table) {
            $table->unique(['city_id','recorded_at'], 'weather_logs_city_recorded_unique');
            $table->dropUnique('weather_logs_city_time_source_unique');
        });
    }
};
