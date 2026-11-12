<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commercial opportunity analysis: editable catalog (services, signal
 * definitions and their mapping) + versioned analyses per company with the
 * signals and services they produced (full traceability to findings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_services', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 40);
            $table->unsignedTinyInteger('commercial_value')->default(30); // 0-100, configurable
            $table->json('relevant_categories')->nullable();               // null = every business category
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('opportunity_signal_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 40);
            $table->string('need');
            $table->json('rule');
            $table->string('priority', 10);
            $table->decimal('base_confidence', 3, 2)->default(0.8);
            $table->json('relevant_categories')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('opportunity_signal_service', function (Blueprint $table) {
            $table->foreignId('opportunity_signal_definition_id')->constrained(indexName: 'oss_signal_fk')->cascadeOnDelete();
            $table->foreignId('commercial_service_id')->constrained(indexName: 'oss_service_fk')->cascadeOnDelete();
            $table->primary(['opportunity_signal_definition_id', 'commercial_service_id'], 'opportunity_signal_service_pk');
        });

        Schema::create('opportunity_analyses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('classification', 20);
            $table->decimal('coverage', 5, 2);
            $table->json('breakdown');
            $table->json('inputs');                       // source assessment ids, facts used, insufficient data
            $table->char('input_hash', 64);
            $table->unsignedInteger('profile_version');
            $table->string('scoring_version', 20);
            $table->unsignedSmallInteger('signals_count')->default(0);
            $table->unsignedSmallInteger('services_count')->default(0);
            $table->unsignedTinyInteger('max_severity_rank')->nullable(); // 0 critical … 4 info
            $table->unsignedTinyInteger('service_potential')->nullable();
            $table->unsignedTinyInteger('data_confidence')->nullable();
            $table->boolean('is_latest')->default(true);
            $table->string('trigger', 30)->default('manual');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('computed_at');
            $table->timestamps();
            $table->index(['company_id', 'is_latest']);
            $table->index(['is_latest', 'score']);
            $table->index(['is_latest', 'classification']);
        });

        Schema::create('opportunity_signals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_analysis_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_signal_definition_id')->nullable()->constrained(indexName: 'opp_signals_definition_fk')->nullOnDelete();
            $table->string('code', 60);
            $table->string('name');
            $table->string('category', 40);
            $table->string('need');
            $table->string('priority', 10);
            $table->decimal('confidence', 3, 2);
            $table->decimal('relevance', 3, 2);
            $table->json('evidence');                      // finding refs / facts that triggered it
            $table->timestamps();
            $table->unique(['opportunity_analysis_id', 'code']);
            $table->index(['company_id', 'code']);
        });

        Schema::create('opportunity_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_analysis_id')->constrained()->cascadeOnDelete();
            $table->foreignId('commercial_service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 60);
            $table->string('name');
            $table->decimal('priority_score', 6, 2);
            $table->json('signal_codes');
            $table->timestamps();
            $table->unique(['opportunity_analysis_id', 'code']);
            $table->index('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_services');
        Schema::dropIfExists('opportunity_signals');
        Schema::dropIfExists('opportunity_analyses');
        Schema::dropIfExists('opportunity_signal_service');
        Schema::dropIfExists('opportunity_signal_definitions');
        Schema::dropIfExists('commercial_services');
    }
};
