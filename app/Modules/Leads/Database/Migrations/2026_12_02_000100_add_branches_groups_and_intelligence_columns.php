<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LeadScope 2.0, phase 2: company groups, branches (locations) and the columns denormalized from current facts
 * (sector, size, number of locations), the fiscal id and the Lead Score, used only to filter and sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_groups', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 200);
            $table->string('normalized_name', 200)->index();
            $table->string('website_domain')->nullable()->index();
            $table->string('tax_id', 40)->nullable();
            $table->char('country', 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('company_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('label', 200)->nullable();
            $table->string('formatted_address', 500)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('region', 120)->nullable();
            $table->char('country', 2)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('google_place_id')->nullable()->unique();
            $table->string('phone', 40)->nullable();
            $table->string('source', 40);
            $table->string('source_reference', 500)->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index(); // provider coordinates/content are cached ≤ 30 days
            $table->boolean('is_headquarters')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'city']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->string('sector_code', 60)->nullable()->index();
            $table->string('size_band', 20)->nullable()->index();
            $table->decimal('size_confidence', 3, 2)->nullable();
            $table->unsignedSmallInteger('locations_count')->nullable()->index();
            $table->string('tax_id', 40)->nullable();
            $table->string('tax_id_type', 10)->nullable();
            $table->string('tax_id_source', 40)->nullable();
            $table->string('tax_id_source_reference', 500)->nullable();
            $table->foreignId('group_id')->nullable()->constrained('company_groups')->nullOnDelete();
            $table->unsignedTinyInteger('lead_score')->nullable()->index();
            $table->string('lead_category', 20)->nullable()->index();
            $table->index(['country', 'tax_id']);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['country', 'tax_id']);
            $table->dropConstrainedForeignId('group_id');
            $table->dropIndex(['sector_code']);
            $table->dropIndex(['size_band']);
            $table->dropIndex(['locations_count']);
            $table->dropIndex(['lead_score']);
            $table->dropIndex(['lead_category']);
            $table->dropColumn(['sector_code', 'size_band', 'size_confidence', 'locations_count', 'tax_id', 'tax_id_type', 'tax_id_source', 'tax_id_source_reference', 'lead_score', 'lead_category']);
        });
        Schema::dropIfExists('company_locations');
        Schema::dropIfExists('company_groups');
    }
};
