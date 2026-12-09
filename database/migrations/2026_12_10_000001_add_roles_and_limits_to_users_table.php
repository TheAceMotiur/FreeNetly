<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('user')->index();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->unsignedInteger('max_websites')->nullable();
            $table->unsignedInteger('max_databases')->nullable();
            $table->unsignedInteger('max_mailboxes')->nullable();
            $table->unsignedInteger('max_ftp_accounts')->nullable();
            $table->unsignedInteger('max_disk_mb')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role',
                'suspended_at',
                'last_login_at',
                'max_websites',
                'max_databases',
                'max_mailboxes',
                'max_ftp_accounts',
                'max_disk_mb',
            ]);
        });
    }
};
