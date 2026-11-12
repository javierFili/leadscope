<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title');
            $table->string('language', 5);
            $table->string('status', 20)->index();
            $table->unsignedInteger('current_version')->default(0);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('tracked_process_id')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'type', 'language']);
        });

        // Every generation is kept with the exact data it was built from.
        Schema::create('report_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('data_snapshot');
            $table->string('file_path');
            $table->unsignedInteger('file_size');
            $table->char('checksum', 64);
            $table->foreignId('website_analysis_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at');
            $table->timestamps();
            $table->unique(['report_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_versions');
        Schema::dropIfExists('reports');
    }
};
