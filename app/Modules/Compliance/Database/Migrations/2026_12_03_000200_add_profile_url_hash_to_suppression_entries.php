<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Multichannel suppression (phase 3): a public profile (e.g. LinkedIn) can be suppressed by the hash of its URL. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppression_entries', function (Blueprint $table) {
            $table->char('profile_url_hash', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('suppression_entries', function (Blueprint $table) {
            $table->dropIndex(['profile_url_hash']);
            $table->dropColumn('profile_url_hash');
        });
    }
};
