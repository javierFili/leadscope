<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Google Places retention (decision D4 option b, 2026-12-01): the name and address copied
 * from Places into a discovery result are removed after the retention period; this column
 * records when. The provider id (place_id) is kept, as Google allows. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discovery_results', function (Blueprint $table) {
            $table->timestamp('data_purged_at')->nullable()->after('candidate_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('discovery_results', function (Blueprint $table) {
            $table->dropColumn('data_purged_at');
        });
    }
};
