<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Denormalized by Outreach when an email is actually sent; powers the "Email sent" leads tab. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('last_email_sent_at')->nullable()->after('last_analyzed_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropIndex(['last_email_sent_at']);
            $table->dropColumn('last_email_sent_at');
        });
    }
};
