<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM (LeadScope 2.0, phase 1). company_person_id is a logical reference until phase 3 creates company_people;
 * communications → email_deliveries is logical so the contact history survives if an email is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_person_id')->nullable()->index(); // logical (company_people, phase 3)
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->string('stage', 30)->index();
            $table->json('service_codes')->nullable();
            $table->decimal('estimated_amount', 14, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedTinyInteger('probability')->nullable();
            $table->date('expected_close_date')->nullable();
            $table->timestamp('next_activity_at')->nullable()->index();
            $table->string('source', 40)->nullable();
            $table->string('lost_reason', 40)->nullable();
            $table->text('lost_notes')->nullable();
            $table->decimal('won_amount', 14, 2)->nullable();
            $table->timestamp('won_at')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            // A stage proposed by an event (e.g. email approved); the user confirms or dismisses it.
            $table->string('suggested_stage', 30)->nullable();
            $table->string('suggested_reason', 255)->nullable();
            $table->timestamp('suggested_at')->nullable();
            $table->boolean('created_by_backfill')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['stage', 'owner_id']);
            $table->index(['company_id', 'stage']);
        });

        Schema::create('deal_stage_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->string('from_stage', 30)->nullable();
            $table->string('to_stage', 30);
            $table->string('reason', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('automatic')->default(false);
            $table->string('triggered_by', 60)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['deal_id', 'created_at']);
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->timestamp('scheduled_at')->index();
            $table->unsignedSmallInteger('duration_min')->default(30);
            $table->string('channel', 20)->default('video'); // in_person | video | phone
            $table->string('location', 500)->nullable();
            $table->json('attendees')->nullable();
            $table->text('agenda')->nullable();
            $table->text('notes')->nullable();
            $table->string('outcome', 40)->nullable(); // held | no_show | rescheduled | cancelled
            $table->unsignedBigInteger('prep_ai_analysis_id')->nullable(); // logical (phase 4)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 200);
            $table->string('status', 20)->default('draft'); // draft | sent | accepted | rejected
            $table->decimal('amount', 14, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->longText('body_html');
            $table->unsignedBigInteger('ai_analysis_id')->nullable(); // logical (phase 4)
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['deal_id', 'version']);
        });

        Schema::create('crm_activities', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_person_id')->nullable(); // logical (phase 3)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('direction', 10)->default('outbound'); // outbound | inbound | internal
            $table->string('subject', 255);
            $table->text('body')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('outcome', 40)->nullable();
            $table->boolean('automatic')->default(false);
            $table->string('related_type', 40)->nullable(); // email_delivery | meeting | proposal
            $table->unsignedBigInteger('related_id')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
            $table->index(['user_id', 'due_at', 'done_at']);
            $table->index(['related_type', 'related_id']);
        });

        Schema::create('communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_person_id')->nullable(); // logical (phase 3)
            $table->string('channel', 20); // email | linkedin | phone | whatsapp | in_person
            $table->string('direction', 10)->default('outbound');
            $table->timestamp('occurred_at');
            $table->string('summary', 500);
            $table->unsignedBigInteger('email_delivery_id')->nullable()->unique(); // logical: one communication per sent email
            $table->unsignedBigInteger('outreach_message_id')->nullable(); // logical (phase 4)
            $table->string('approval_reference', 80)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['company_id', 'occurred_at']);
            $table->index(['channel', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communications');
        Schema::dropIfExists('crm_activities');
        Schema::dropIfExists('proposals');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('deal_stage_history');
        Schema::dropIfExists('deals');
    }
};
