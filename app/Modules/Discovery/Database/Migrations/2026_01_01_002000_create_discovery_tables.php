<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 40);
            $table->string('status', 20)->index();
            $table->json('criteria');
            $table->string('label');
            $table->unsignedSmallInteger('max_results');
            $table->unsignedSmallInteger('results_found')->default(0);
            $table->unsignedSmallInteger('companies_created')->default(0);
            $table->unsignedSmallInteger('companies_updated')->default(0);
            $table->unsignedSmallInteger('pending_review')->default(0);
            $table->unsignedSmallInteger('skipped')->default(0);
            $table->unsignedSmallInteger('requests_made')->default(0);
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('tracked_process_id')->nullable();
            $table->uuid('correlation_id')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('discovery_queries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discovery_run_id')->constrained()->cascadeOnDelete();
            $table->string('operation', 40);
            $table->json('request'); // provider request body WITHOUT credentials
            $table->unsignedTinyInteger('page_number')->default(1);
            $table->unsignedSmallInteger('results_count')->default(0);
            $table->boolean('success');
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('discovery_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discovery_run_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('name');
            $table->string('address', 500)->nullable();
            // Normalized candidate kept only while the provider retention policy allows it.
            $table->json('candidate')->nullable();
            $table->timestamp('candidate_expires_at')->nullable()->index();
            $table->string('match_classification', 30);
            $table->unsignedTinyInteger('match_score')->default(0);
            $table->json('match_reasons')->nullable();
            $table->foreignId('matched_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('action', 20)->index(); // created | updated | pending_review | skipped | linked | ignored
            $table->string('skip_reason')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['discovery_run_id', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_results');
        Schema::dropIfExists('discovery_queries');
        Schema::dropIfExists('discovery_runs');
    }
};
