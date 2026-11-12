<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_analyses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('requested_url', 2048);
            $table->string('final_url', 2048)->nullable();
            $table->string('status', 20)->index();
            $table->string('analysis_version', 10);
            $table->json('strategies');
            $table->json('homepage_signals')->nullable();
            $table->string('homepage_error', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('tracked_process_id')->nullable();
            $table->uuid('correlation_id')->nullable()->index();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });

        // One PageSpeed execution per strategy (mobile / desktop): the analysis history.
        Schema::create('website_analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('strategy', 10);
            $table->string('status', 20);
            $table->string('url_analyzed', 2048)->nullable();
            $table->string('lighthouse_version', 20)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->unsignedTinyInteger('performance_score')->nullable();
            $table->unsignedTinyInteger('accessibility_score')->nullable();
            $table->unsignedTinyInteger('best_practices_score')->nullable();
            $table->unsignedTinyInteger('seo_score')->nullable();
            $table->boolean('has_field_data')->default(false);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->unique(['website_analysis_id', 'strategy']);
        });

        Schema::create('website_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_analysis_run_id')->constrained()->cascadeOnDelete();
            $table->string('key', 20);
            $table->string('source', 10); // field | lab
            $table->decimal('value', 14, 4);
            $table->string('unit', 10);
            $table->string('display_value', 50)->nullable();
            $table->string('rating', 20)->nullable();
            $table->string('scope', 10)->nullable(); // url | origin (field data only)
            $table->unique(['website_analysis_run_id', 'key', 'source'], 'website_metrics_unique');
        });

        Schema::create('website_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_analysis_run_id')->constrained()->cascadeOnDelete();
            $table->string('audit_id', 80);
            $table->string('category', 20);
            $table->string('title');
            $table->decimal('score', 4, 3)->nullable();
            $table->string('score_display_mode', 20)->nullable();
            $table->string('display_value')->nullable();
            $table->decimal('weight', 6, 2)->default(0);
            $table->boolean('passed')->nullable();
            $table->index(['website_analysis_run_id', 'category']);
        });

        Schema::create('website_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_analysis_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 60);
            $table->string('title');
            $table->string('category', 30);
            $table->string('severity', 10);
            $table->text('description');
            $table->text('evidence');
            $table->text('recommendation');
            $table->string('source_metric', 80)->nullable();
            $table->string('source', 10); // rules | ai
            $table->decimal('confidence', 3, 2)->default(1);
            // Logical reference to ai_analyses.id (AIAnalysis depends on this module, not vice versa).
            $table->unsignedBigInteger('ai_analysis_id')->nullable()->index();
            $table->boolean('is_reviewed')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_findings');
        Schema::dropIfExists('website_audits');
        Schema::dropIfExists('website_metrics');
        Schema::dropIfExists('website_analysis_runs');
        Schema::dropIfExists('website_analyses');
    }
};
