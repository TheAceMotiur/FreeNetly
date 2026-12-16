<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->boolean('suspended')->default(false)->after('active');
        });

        Schema::table('subdomains', function (Blueprint $table) {
            $table->boolean('https')->default(false)->after('root');
        });

        Schema::table('cron_jobs', function (Blueprint $table) {
            $table->timestamp('last_run_at')->nullable();
            $table->integer('last_exit_code')->nullable();
            $table->text('last_output')->nullable();
        });

        Schema::table('database_backups', function (Blueprint $table) {
            $table->timestamp('offsite_at')->nullable()->after('size');
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->string('git_repo')->nullable();
            $table->string('git_branch', 120)->default('main');
            $table->string('git_folder', 190)->default('public_html');
            $table->timestamp('git_deployed_at')->nullable();
            $table->string('git_commit', 80)->nullable();
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            $table->string('scopes', 80)->default('read,write');
        });

        Schema::create('user_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64);
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'used_at']);
        });

        Schema::create('account_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 120);
            $table->string('level', 16)->default('warn');
            $table->string('text', 500);
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_alerts');
        Schema::dropIfExists('user_recovery_codes');

        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropColumn('scopes');
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn(['git_repo', 'git_branch', 'git_folder', 'git_deployed_at', 'git_commit']);
        });

        Schema::table('database_backups', function (Blueprint $table) {
            $table->dropColumn('offsite_at');
        });

        Schema::table('cron_jobs', function (Blueprint $table) {
            $table->dropColumn(['last_run_at', 'last_exit_code', 'last_output']);
        });

        Schema::table('subdomains', function (Blueprint $table) {
            $table->dropColumn('https');
        });

        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn('suspended');
        });
    }
};
