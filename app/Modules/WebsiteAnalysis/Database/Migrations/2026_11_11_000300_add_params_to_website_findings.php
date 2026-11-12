<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_findings', function (Blueprint $table) {
            // Rule findings store English templates; params fill their :placeholders when translated.
            $table->json('params')->nullable()->after('recommendation');
        });
    }

    public function down(): void
    {
        Schema::table('website_findings', fn (Blueprint $table) => $table->dropColumn('params'));
    }
};
