<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Facts about a company with evidence, source, date, confidence and type (LeadScope 2.0, phase 2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->json('value')->nullable();
            $table->string('fact_type', 12); // fact | inference | unknown
            $table->decimal('confidence', 3, 2);
            $table->string('source_type', 30); // website | assessment | places | discovery | registry | provider | manual | ai
            $table->string('source_reference', 500)->nullable();
            $table->json('evidence')->nullable();
            $table->timestamp('observed_at');
            $table->timestamp('expires_at')->nullable()->index();
            $table->boolean('is_current')->default(true);
            $table->string('subject', 120)->nullable(); // discriminates multi-valued keys (e.g. technology "WordPress")
            $table->string('produced_by', 60);
            $table->unsignedBigInteger('ai_analysis_id')->nullable(); // logical (AIAnalysis)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'key', 'is_current']);
            $table->index(['key', 'is_current']);
            $table->index(['key', 'subject', 'is_current']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_facts');
    }
};
