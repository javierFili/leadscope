<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Strength of the evidence behind a signal: observed / declared / provider / inferred. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunity_signals', function (Blueprint $table) {
            $table->string('evidence_type', 12)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('opportunity_signals', function (Blueprint $table) {
            $table->dropColumn('evidence_type');
        });
    }
};
