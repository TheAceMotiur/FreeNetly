<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The parity work: mail tools, scheduled backups, extra domains, security,
     * reseller plans, webhooks, DNS extras and account lifecycle fields.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login_ips', 500)->nullable();
            $table->boolean('notify_limits')->default(true);
            $table->boolean('notify_ssl')->default(true);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('winback_sent_at')->nullable();
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->boolean('autossl')->default(true);
            $table->string('backup_frequency', 20)->default('off');
            $table->unsignedInteger('backup_keep')->default(5);
            $table->string('backup_target')->nullable();
            $table->json('php_settings')->nullable();
        });

        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->text('autoresponder')->nullable();
            $table->string('autoresponder_subject')->nullable();
            $table->boolean('spam_filter')->default(false);
        });

        Schema::create('mail_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->string('catch_all')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'domain']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedBigInteger('owner_id')->nullable()->index();
        });

        Schema::table('ftp_accounts', function (Blueprint $table) {
            $table->string('allowed_ips', 500)->nullable();
        });

        Schema::table('database_instances', function (Blueprint $table) {
            $table->string('remote_host')->default('localhost');
            $table->string('privileges', 120)->default('ALL');
        });

        Schema::table('ssl_certificates', function (Blueprint $table) {
            $table->timestamp('alerted_at')->nullable();
        });

        Schema::table('dns_zones', function (Blueprint $table) {
            $table->boolean('dnssec')->default(false);
        });

        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('url');
            $table->string('secret', 80);
            $table->json('events');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('last_status')->nullable();
            $table->timestamp('last_called_at')->nullable();
            $table->timestamps();
        });

        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45)->unique();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('blocked_until')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_ips');
        Schema::dropIfExists('webhooks');
        Schema::dropIfExists('mail_domains');

        Schema::table('dns_zones', function (Blueprint $table) {
            $table->dropColumn('dnssec');
        });

        Schema::table('ssl_certificates', function (Blueprint $table) {
            $table->dropColumn('alerted_at');
        });

        Schema::table('database_instances', function (Blueprint $table) {
            $table->dropColumn(['remote_host', 'privileges']);
        });

        Schema::table('ftp_accounts', function (Blueprint $table) {
            $table->dropColumn('allowed_ips');
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('owner_id');
        });

        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->dropColumn(['autoresponder', 'autoresponder_subject', 'spam_filter']);
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn([
                'parent_id',
                'autossl',
                'backup_frequency',
                'backup_keep',
                'backup_target',
                'php_settings',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['login_ips', 'notify_limits', 'notify_ssl', 'trial_ends_at', 'winback_sent_at']);
        });
    }
};
