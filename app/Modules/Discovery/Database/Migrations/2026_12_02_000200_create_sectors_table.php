<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Own B2B sector taxonomy (LeadScope 2.0, phase 2), mapped to Google place types and search terms. Editable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sectors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('sectors')->nullOnDelete();
            $table->string('name_es', 120);
            $table->string('name_en', 120);
            $table->json('google_types')->nullable();
            $table->json('search_terms')->nullable(); // {"es": [...], "pt": [...], "en": [...]}
            $table->json('ciiu_codes')->nullable();
            $table->unsignedTinyInteger('icp_fit')->default(50); // 0-100, input of the Lead Score
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sectors');
    }
};
