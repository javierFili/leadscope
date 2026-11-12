<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('score_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->unique(); // website | opportunity
            $table->string('name');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('score_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('score_profile_id')->constrained()->cascadeOnDelete();
            $table->string('factor', 40);
            $table->string('label');
            $table->unsignedTinyInteger('weight');
            $table->string('description', 500)->nullable();
            $table->timestamps();
            $table->unique(['score_profile_id', 'factor']);
        });

        Schema::create('score_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('score_profile_id')->constrained();
            $table->unsignedInteger('profile_version');
            $table->string('type', 20);
            $table->unsignedTinyInteger('score')->nullable();
            $table->decimal('coverage', 5, 2);
            $table->foreignId('website_analysis_id')->nullable()->constrained()->nullOnDelete();
            $table->json('reasons')->nullable();
            $table->timestamp('calculated_at');
            $table->timestamps();
            $table->index(['company_id', 'type', 'id']);
        });

        Schema::create('score_factors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('score_result_id')->constrained()->cascadeOnDelete();
            $table->string('factor', 40);
            $table->string('label');
            $table->decimal('value', 5, 2)->nullable(); // 0-100, null = not available
            $table->unsignedTinyInteger('weight');
            $table->decimal('contribution', 5, 2)->nullable();
            $table->boolean('available');
            $table->string('detail', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('score_factors');
        Schema::dropIfExists('score_results');
        Schema::dropIfExists('score_rules');
        Schema::dropIfExists('score_profiles');
    }
};
