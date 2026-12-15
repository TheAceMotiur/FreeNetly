<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosting_packages', function (Blueprint $table) {
            $table->unsignedSmallInteger('mailboxes')->default(10)->after('parked_domains');
            $table->unsignedSmallInteger('mail_aliases')->default(10)->after('mailboxes');
        });
    }

    public function down(): void
    {
        Schema::table('hosting_packages', function (Blueprint $table) {
            $table->dropColumn(['mailboxes', 'mail_aliases']);
        });
    }
};
