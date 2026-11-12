<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('email')->index();
            // Logical reference: Compliance does not depend on Leads.
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('channel', 20);
            $table->string('purpose', 60);
            $table->string('legal_basis', 30);
            $table->string('source', 255);           // where/how consent was obtained
            $table->timestamp('obtained_at');
            $table->text('evidence');                // description / reference of the proof
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revocation_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('legal_reviews', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('email')->nullable()->index();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('channel', 20);
            $table->string('purpose', 60);
            $table->string('outcome', 20);           // approved | rejected
            $table->string('legal_basis', 30)->nullable();
            $table->text('notes');
            $table->date('valid_until')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('suppression_entries', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable()->index();
            $table->string('domain')->nullable()->index();
            $table->string('reason', 500);
            $table->string('source', 30);            // manual | opt_out | bounce | complaint
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lift_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('opt_out_records', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('channel', 20);
            $table->string('source', 30);            // unsubscribe_link | manual | reply
            $table->text('notes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opt_out_records');
        Schema::dropIfExists('suppression_entries');
        Schema::dropIfExists('legal_reviews');
        Schema::dropIfExists('consent_records');
    }
};
