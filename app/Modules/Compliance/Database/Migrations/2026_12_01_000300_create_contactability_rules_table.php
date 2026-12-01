<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contactability matrix (LeadScope 2.0): country × channel × recipient type × data source
 * → rule. Only rows with status "reviewed" enable contact; a country/channel without a
 * reviewed rule is blocked. Edits create a new version (the previous one is retired).
 * Also: multichannel suppression columns. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contactability_rules', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('country_code', 2);
            $table->string('channel', 30);            // email | phone | whatsapp | linkedin_manual | sms
            $table->string('recipient_type', 30);     // generic_corporate | named_professional | personal | any
            $table->string('source_type', 30);        // published_official | provider_authorized | manual | inbound | inferred | any
            $table->string('rule', 30);               // allowed_optout | legitimate_interest | consent_required | review_required | blocked
            $table->json('requirements')->nullable(); // e.g. {"source_notice": true, "subject_prefix": "PUBLICIDAD"}
            $table->text('platform_restrictions')->nullable();
            $table->unsignedSmallInteger('retention_days')->nullable();
            $table->string('legal_reference', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft'); // draft | reviewed | retired
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['country_code', 'channel', 'recipient_type', 'source_type', 'version'], 'contactability_rules_unique_version');
            $table->index(['country_code', 'channel', 'status']);
        });

        Schema::table('suppression_entries', function (Blueprint $table) {
            $table->string('channel', 20)->nullable()->after('domain'); // null = every channel
            $table->string('phone_normalized', 32)->nullable()->after('channel')->index();
            $table->char('value_hash', 64)->nullable()->after('phone_normalized')->index(); // sha256 of the normalized address, kept after erasure
        });
    }

    public function down(): void
    {
        Schema::table('suppression_entries', function (Blueprint $table) {
            $table->dropIndex(['phone_normalized']);
            $table->dropIndex(['value_hash']);
            $table->dropColumn(['channel', 'phone_normalized', 'value_hash']);
        });
        Schema::dropIfExists('contactability_rules');
    }
};
