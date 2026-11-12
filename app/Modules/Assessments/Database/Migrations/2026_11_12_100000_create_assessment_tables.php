<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared persistence of the assessment engine (Security + Technical assessments).
 * One row per execution keeps the history; findings keep evidence (size-limited),
 * analyzer and scoring versions for traceability. Deleting a company cascades.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);                    // security | technical | ...
            $table->string('status', 24)->index();
            $table->string('target_url', 2048)->nullable();
            $table->string('target_host')->nullable();
            $table->string('engine_version', 10);
            $table->unsignedTinyInteger('score')->nullable();
            $table->decimal('coverage', 5, 2)->nullable();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->unsignedInteger('score_profile_version')->nullable();
            $table->string('scoring_version', 20)->nullable();
            $table->json('score_breakdown')->nullable();
            $table->json('summary')->nullable();           // counts by severity / category coverage
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('trigger', 30)->default('manual');
            $table->unsignedBigInteger('tracked_process_id')->nullable();
            $table->uuid('correlation_id')->nullable()->index();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'type', 'id']);
            $table->index(['type', 'status', 'finished_at']);
        });

        Schema::create('assessment_analyzer_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->string('analyzer', 40);
            $table->string('category', 30);
            $table->string('analyzer_version', 20);
            $table->string('status', 20);
            $table->json('data')->nullable();               // structured observations (size-limited)
            $table->string('message', 1000)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['assessment_id', 'analyzer']);
        });

        Schema::create('assessment_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('analyzer', 40);
            $table->string('analyzer_version', 20);
            $table->string('code', 80);
            $table->string('category', 30);
            $table->string('status', 20);
            $table->string('severity', 10);
            $table->decimal('confidence', 3, 2)->default(1);
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('recommendation')->nullable();
            $table->json('params')->nullable();
            $table->json('evidence')->nullable();
            $table->string('affected', 2048)->nullable();
            $table->string('reference', 500)->nullable();
            $table->char('fingerprint', 40);                 // stable id across executions (diffs)
            $table->timestamp('detected_at');
            $table->timestamps();
            $table->unique(['assessment_id', 'fingerprint']);
            $table->index(['company_id', 'type', 'status']);
            $table->index(['type', 'status', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_findings');
        Schema::dropIfExists('assessment_analyzer_runs');
        Schema::dropIfExists('assessments');
    }
};
