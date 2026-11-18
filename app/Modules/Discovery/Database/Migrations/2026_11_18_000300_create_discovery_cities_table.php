<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reference data for the search modal: cities/towns per country (GeoNames, CC BY 4.0), seeded by DiscoveryCitySeeder. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_cities', function (Blueprint $table) {
            $table->id();
            $table->char('country_code', 2);
            $table->unsignedInteger('geoname_id')->unique();
            $table->string('name', 160);
            $table->string('ascii_name', 160);
            $table->string('region', 120)->nullable();
            $table->decimal('latitude', 9, 5);
            $table->decimal('longitude', 9, 5);
            $table->unsignedInteger('population')->default(0);
            $table->index(['country_code', 'population']);
            $table->index(['country_code', 'name']);
            $table->index(['country_code', 'ascii_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_cities');
    }
};
