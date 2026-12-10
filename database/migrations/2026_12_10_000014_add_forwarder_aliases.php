<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A forward-only alias takes the mail for one name and sends it on. It has no
 * mailbox, so it does not count against the mailbox limit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mail_accounts', 'forwarder')) {
            Schema::table('mail_accounts', fn (Blueprint $table) => $table->boolean('forwarder')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('mail_accounts', fn (Blueprint $table) => $table->dropColumn('forwarder'));
    }
};
