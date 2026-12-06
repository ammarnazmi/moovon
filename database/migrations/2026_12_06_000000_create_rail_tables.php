<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lines', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('code');
            $table->string('name');
            $table->string('category');
            $table->string('color', 6);
            $table->string('text_color', 6);
        });

        Schema::create('stations', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('line_id')->index();
            $table->string('name')->index();
            $table->decimal('lat', 9, 6);
            $table->decimal('lon', 9, 6);
        });

        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->string('line_id');
            $table->unsignedTinyInteger('direction_id');
            $table->string('headsign');
            $table->string('from_station_id')->index();
            $table->string('to_station_id');
            $table->unsignedInteger('seconds');
        });

        Schema::create('headways', function (Blueprint $table) {
            $table->id();
            $table->string('line_id');
            $table->unsignedTinyInteger('direction_id');
            $table->string('service_id');
            $table->unsignedInteger('start_seconds');
            $table->unsignedInteger('end_seconds');
            $table->unsignedInteger('headway_seconds');
            $table->index(['line_id', 'direction_id', 'service_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('headways');
        Schema::dropIfExists('segments');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('lines');
    }
};
