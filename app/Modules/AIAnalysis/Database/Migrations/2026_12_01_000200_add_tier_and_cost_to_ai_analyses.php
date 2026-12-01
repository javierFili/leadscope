<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Analysis tier (basic|standard|deep, config/llm.php) and the cost recorded for the run. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_analyses', function (Blueprint $table) {
            $table->string('tier', 10)->nullable()->after('provider');
            $table->decimal('estimated_cost_usd', 10, 6)->nullable()->after('output_tokens');
        });
    }

    public function down(): void
    {
        Schema::table('ai_analyses', function (Blueprint $table) {
            $table->dropColumn(['tier', 'estimated_cost_usd']);
        });
    }
};
