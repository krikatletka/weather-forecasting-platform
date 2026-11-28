<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('weather_predictions', function (Blueprint $table) {
            $table->unsignedSmallInteger('algorithm_version')->default(1);
            $table->string('actual_source', 30)->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('weather_predictions', function (Blueprint $table) {
            $table->dropColumn(['algorithm_version', 'actual_source']);
        });
    }
};
