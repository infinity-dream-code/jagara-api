<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospitals', function (Blueprint $table) {
            $table->id();
            $table->string('kode_rs', 32)->nullable()->unique();
            $table->string('name');
            $table->string('phone', 64)->nullable();
            $table->text('address')->nullable();
            $table->string('region')->nullable();
            $table->string('facility_class', 64)->nullable();
            $table->unsignedInteger('bed_count')->default(0);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('latitude_osm', 10, 7)->nullable();
            $table->decimal('longitude_osm', 10, 7)->nullable();
            $table->string('coords_source', 32)->default('csv');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['latitude', 'longitude']);
            $table->index(['latitude_osm', 'longitude_osm']);
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hospitals');
    }
};
