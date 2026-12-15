<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            // The panel needs the clear password to sign the mailbox in to
            // webmail. The column is encrypted with APP_KEY.
            $table->text('webmail_password')->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn('webmail_password');
        });
    }
};
