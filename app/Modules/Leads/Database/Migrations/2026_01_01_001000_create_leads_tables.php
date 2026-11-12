<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('normalized_name')->index();
            $table->string('business_category', 60)->nullable()->index();
            $table->text('description')->nullable();
            $table->string('website', 2048)->nullable();
            $table->string('website_domain')->nullable()->index();
            $table->string('phone', 40)->nullable();
            $table->string('phone_normalized', 32)->nullable()->index();
            $table->string('email')->nullable();
            $table->string('formatted_address', 500)->nullable();
            $table->string('street')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('area', 120)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->char('country', 2)->nullable()->index();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('google_place_id')->nullable()->unique();
            $table->string('business_status', 40)->nullable();
            // Provider-cached reputation data (subject to provider retention policy).
            $table->decimal('rating', 2, 1)->nullable();
            $table->unsignedInteger('ratings_count')->nullable();
            $table->string('commercial_status', 20)->default('new');
            $table->unsignedTinyInteger('website_score')->nullable()->index();
            $table->unsignedTinyInteger('opportunity_score')->nullable()->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_enriched_at')->nullable();
            $table->timestamp('last_analyzed_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['commercial_status', 'created_at']);
            $table->index(['city', 'area']);
            $table->index(['latitude', 'longitude']);
        });

        // Data provenance: which provider supplied which fields, when, and until when it may be kept.
        Schema::create('company_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);
            $table->string('source_type', 20)->default('provider'); // provider | manual | import
            $table->string('external_id')->nullable();
            $table->json('fields_provided')->nullable();
            $table->json('payload')->nullable();
            $table->string('attribution')->nullable();
            // Logical link to discovery_runs.id (Discovery depends on Leads, not the opposite).
            $table->unsignedBigInteger('discovery_run_id')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'provider', 'external_id']);
            $table->index(['provider', 'external_id']);
        });

        Schema::create('company_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // email | phone | website | contact_form
            $table->string('value', 500);
            $table->string('normalized_value', 500);
            $table->string('label', 120)->nullable();
            $table->string('source', 40);
            $table->string('source_reference', 500)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'type', 'normalized_value'], 'company_contacts_unique_value');
            $table->index(['type', 'normalized_value']);
        });

        Schema::create('company_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('company_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('company_favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_favorites');
        Schema::dropIfExists('company_status_history');
        Schema::dropIfExists('company_notes');
        Schema::dropIfExists('company_contacts');
        Schema::dropIfExists('company_sources');
        Schema::dropIfExists('companies');
    }
};
