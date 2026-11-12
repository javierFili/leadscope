<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per HTTP attempt to an external provider (no secrets, no query strings).
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('operation', 60);
            $table->string('method', 10);
            $table->string('endpoint', 500);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->boolean('success');
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_type', 60)->nullable();
            $table->text('error_message')->nullable();
            $table->uuid('correlation_id')->nullable()->index();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['provider', 'created_at']);
            $table->index(['success', 'created_at']);
        });

        // Consumption accounting (requests, tokens...) used for cost control.
        Schema::create('provider_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('operation', 60);
            $table->string('unit', 30); // request | input_tokens | output_tokens
            $table->unsignedInteger('quantity');
            $table->decimal('estimated_cost_usd', 10, 6)->nullable();
            $table->string('model', 80)->nullable();
            $table->foreignId('integration_log_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('correlation_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['provider', 'unit', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_usage_logs');
        Schema::dropIfExists('integration_logs');
    }
};
