<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LeadScope 2.0, phase 3 (Contact Intelligence): people of a company with origin, source, date obtained and expiry;
 * provenance and verification of every contact channel. Backfill: `php artisan leads:backfill-contact-provenance`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_people', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 80)->nullable();
            $table->string('last_name', 80)->nullable();
            $table->string('full_name', 160);
            $table->string('job_title', 160)->nullable();
            $table->string('role_code', 40)->nullable();
            $table->string('department', 60)->nullable();
            $table->string('seniority', 20)->nullable();
            $table->string('profile_url', 500)->nullable();
            $table->char('profile_url_hash', 64)->nullable()->index();
            $table->string('origin', 30); // published_official | provider_authorized | manual | inbound | inferred
            $table->string('source', 40);
            $table->string('source_reference', 500)->nullable();
            $table->timestamp('obtained_at');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('verified_at')->nullable();
            $table->string('contact_restriction', 30)->nullable(); // none | do_not_contact | opted_out | pending_review
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'role_code']);
            $table->index('full_name');
        });

        Schema::table('company_contacts', function (Blueprint $table) {
            $table->foreignId('company_person_id')->nullable()->constrained('company_people')->nullOnDelete();
            $table->string('origin', 30)->nullable();
            $table->string('verification_status', 20)->nullable(); // verified | accept_all | unknown | invalid | unverified
            $table->string('verification_method', 40)->nullable(); // provider:<name> | reply_received | manual
            $table->timestamp('obtained_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->char('country_code', 2)->nullable();
            $table->string('subject_type', 30)->nullable(); // generic_corporate | role_based | named_professional | personal
        });
    }

    public function down(): void
    {
        Schema::table('company_contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_person_id');
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['origin', 'verification_status', 'verification_method', 'obtained_at', 'expires_at', 'country_code', 'subject_type']);
        });
        Schema::dropIfExists('company_people');
    }
};
