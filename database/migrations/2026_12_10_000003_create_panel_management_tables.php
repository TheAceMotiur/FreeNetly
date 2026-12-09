<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plans, sign-in history, account attribution on the log and site backups.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('notes')->nullable();
            $table->unsignedInteger('max_websites')->nullable();
            $table->unsignedInteger('max_databases')->nullable();
            $table->unsignedInteger('max_mailboxes')->nullable();
            $table->unsignedInteger('max_ftp_accounts')->nullable();
            $table->unsignedInteger('max_disk_mb')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreignId('actor_id')->nullable()->after('actor')->index();
        });

        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('email');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('successful')->default(true);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('website_backups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('website_backups');
        Schema::dropIfExists('login_events');

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('actor_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
        });

        Schema::dropIfExists('plans');
    }
};
