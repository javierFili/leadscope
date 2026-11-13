<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Italian VAT number (Partita IVA) with provenance: where it was read and when. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('vat_number', 11)->nullable()->index()->after('email');
            $table->string('vat_source', 40)->nullable()->after('vat_number');
            $table->string('vat_source_reference', 500)->nullable()->after('vat_source');
            $table->timestamp('vat_found_at')->nullable()->after('vat_source_reference');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['vat_number']);
            $table->dropColumn(['vat_number', 'vat_source', 'vat_source_reference', 'vat_found_at']);
        });
    }
};
