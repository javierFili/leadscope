<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name');
            $table->string('language', 5);
            $table->string('category', 40);
            $table->string('subject');
            $table->longText('body_html');
            $table->boolean('active')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('subject');
            $table->longText('body_html');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['email_template_id', 'version']);
        });

        Schema::create('email_drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_contact_id')->nullable()->constrained('company_contacts')->nullOnDelete();
            $table->string('to_email')->nullable();
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('subject')->default('');
            $table->longText('body_html');
            $table->string('language', 5)->default('it');
            $table->string('status', 30)->index();
            $table->unsignedInteger('current_version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('approved_version')->nullable();
            $table->json('last_eligibility')->nullable();
            $table->timestamp('eligibility_checked_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('email_draft_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_draft_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('to_email')->nullable();
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('subject');
            $table->longText('body_html');
            $table->string('change_source', 40); // manual | template | ai:<action>
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['email_draft_id', 'version']);
        });

        Schema::create('email_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_draft_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_version_id')->constrained()->cascadeOnDelete();
            $table->string('filename');
            $table->unsignedInteger('size');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['email_draft_id', 'report_version_id']);
        });

        Schema::create('email_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_draft_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('decision', 20); // approved | rejected | changes_requested | comment
            $table->text('comment')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('email_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('email_draft_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('to_email');
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('subject');
            $table->string('status', 20)->index(); // queued | sending | sent | failed | suppressed
            // Prevents duplicate sends of the same draft version to the same recipient.
            $table->char('idempotency_key', 64)->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('message_id')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('queued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('correlation_id')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'queued_at']);
        });

        Schema::create('email_delivery_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_delivery_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['email_delivery_events', 'email_deliveries', 'email_approvals', 'email_attachments', 'email_draft_versions', 'email_drafts', 'email_template_versions', 'email_templates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
