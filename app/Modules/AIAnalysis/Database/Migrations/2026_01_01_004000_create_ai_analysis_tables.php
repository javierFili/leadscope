<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_prompt_versions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('version', 20);
            $table->string('schema_version', 20);
            $table->longText('system_prompt');
            $table->longText('user_template');
            $table->json('schema');
            $table->char('checksum', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['type', 'version']);
        });

        Schema::create('ai_analyses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_analysis_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->string('status', 20)->index();
            $table->string('provider', 40);
            $table->string('model', 80)->nullable();
            $table->foreignId('prompt_version_id')->nullable()->constrained('ai_prompt_versions')->nullOnDelete();
            $table->string('schema_version', 20)->nullable();
            $table->string('language', 5)->default('it');
            // References to the evidence used (ids + hash) instead of a copy of the data.
            $table->json('input_reference')->nullable();
            $table->char('input_hash', 64)->nullable();
            $table->json('context')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->string('stop_reason', 30)->nullable();
            $table->boolean('served_by_fallback')->default(false);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('tracked_process_id')->nullable();
            $table->uuid('correlation_id')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'type', 'created_at']);
        });

        Schema::create('ai_analysis_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_analysis_id')->unique()->constrained('ai_analyses')->cascadeOnDelete();
            $table->json('result');
            $table->json('discarded_items')->nullable();
            $table->timestamp('validated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_analysis_results');
        Schema::dropIfExists('ai_analyses');
        Schema::dropIfExists('ai_prompt_versions');
    }
};
