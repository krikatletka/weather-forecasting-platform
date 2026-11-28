<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->foreignId('weather_log_id')->nullable()->constrained('weather_logs')->nullOnDelete();
            $table->unique(['alert_rule_id', 'weather_log_id'], 'notification_rule_weather_unique');
        });
    }
    public function down(): void {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropUnique('notification_rule_weather_unique');
            $table->dropConstrainedForeignId('weather_log_id');
        });
    }
};
