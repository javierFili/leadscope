<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Parameters for texts stored as English templates and translated on read. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracked_processes', function (Blueprint $table) {
            $table->json('label_params')->nullable()->after('label');
            $table->json('result_params')->nullable()->after('result_message');
        });
    }

    public function down(): void
    {
        Schema::table('tracked_processes', fn (Blueprint $table) => $table->dropColumn(['label_params', 'result_params']));
    }
};
