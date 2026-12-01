<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cost control (LeadScope 2.0, phase 0): versioned unit prices per provider SKU,
 * monthly budgets, and cost attribution on usage rows. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A price change is a NEW row (history is kept); the active price is the latest effective_from <= today.
        Schema::create('provider_prices', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40);
            $table->string('sku', 80);
            $table->string('unit', 30);
            $table->decimal('unit_cost_usd', 14, 8);
            $table->unsignedInteger('free_units_per_month')->nullable();
            $table->date('effective_from');
            $table->string('source_url', 500)->nullable();
            $table->date('verified_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['provider', 'sku', 'effective_from']);
        });

        Schema::create('provider_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 40)->unique(); // "global" or a provider key
            $table->decimal('monthly_limit_usd', 10, 2);
            $table->unsignedTinyInteger('alert_threshold_pct')->default(70);
            $table->boolean('active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('provider_usage_logs', function (Blueprint $table) {
            $table->string('sku', 80)->nullable()->after('unit');
            $table->decimal('unit_cost_usd', 14, 8)->nullable()->after('estimated_cost_usd');
            // Logical references (Integrations must not depend on Leads/AIAnalysis).
            $table->unsignedBigInteger('company_id')->nullable()->after('model');
            $table->unsignedBigInteger('ai_analysis_id')->nullable()->after('company_id');
            $table->string('tier', 10)->nullable()->after('ai_analysis_id');
            $table->index(['provider', 'created_at']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('provider_usage_logs', function (Blueprint $table) {
            $table->dropIndex(['provider', 'created_at']);
            $table->dropIndex(['company_id', 'created_at']);
            $table->dropColumn(['sku', 'unit_cost_usd', 'company_id', 'ai_analysis_id', 'tier']);
        });
        Schema::dropIfExists('provider_budgets');
        Schema::dropIfExists('provider_prices');
    }
};
