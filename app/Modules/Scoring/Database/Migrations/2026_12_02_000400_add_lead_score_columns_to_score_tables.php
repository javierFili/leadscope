<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Explainable scores (LeadScope 2.0, phase 2): model version, input hash, latest flag, missing data, evidence per factor. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('score_results', function (Blueprint $table) {
            $table->string('model_version', 20)->nullable();
            $table->char('input_hash', 64)->nullable();
            $table->boolean('is_latest')->default(false);
            $table->json('missing')->nullable();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->index(['company_id', 'type', 'is_latest']);
        });
        Schema::table('score_factors', function (Blueprint $table) {
            $table->json('evidence')->nullable();
            $table->decimal('confidence', 3, 2)->nullable();
            $table->string('missing_reason', 255)->nullable();
        });

        // Backfill: the newest result per company and type is the latest one.
        DB::statement('UPDATE score_results sr JOIN (SELECT MAX(id) id FROM score_results GROUP BY company_id, type) m ON m.id = sr.id SET sr.is_latest = 1');
    }

    public function down(): void
    {
        Schema::table('score_factors', function (Blueprint $table) {
            $table->dropColumn(['evidence', 'confidence', 'missing_reason']);
        });
        Schema::table('score_results', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'type', 'is_latest']);
            $table->dropColumn(['model_version', 'input_hash', 'is_latest', 'missing', 'confidence']);
        });
    }
};
