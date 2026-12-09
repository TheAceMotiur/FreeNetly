<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The hosting tools: DNS, SSL, apps, cron, statistics, queued host work,
     * API auditing, two-factor sign-in and reseller branding.
     */
    public function up(): void
    {
        Schema::create('dns_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('domain')->unique();
            $table->string('nameserver1')->nullable();
            $table->string('nameserver2')->nullable();
            $table->timestamps();
        });

        Schema::create('dns_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dns_zone_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 12);
            $table->text('content');
            $table->unsignedInteger('ttl')->default(3600);
            $table->unsignedInteger('priority')->nullable();
            $table->timestamps();

            $table->index(['dns_zone_id', 'name']);
        });

        Schema::create('ssl_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('issuer')->nullable();
            $table->string('status')->default('none');
            $table->timestamp('expires_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamps();
        });

        Schema::create('app_installs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('database_id')->nullable()->constrained('database_instances')->nullOnDelete();
            $table->string('app');
            $table->string('version')->nullable();
            $table->string('status')->default('queued');
            $table->string('admin_url')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('cron_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('schedule', 80);
            $table->text('command');
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('usage_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('captured_on');
            $table->unsignedBigInteger('visits')->default(0);
            $table->unsignedBigInteger('bandwidth_mb')->default(0);
            $table->unsignedBigInteger('disk_mb')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'website_id', 'captured_on']);
        });

        Schema::create('host_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('website_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 40);
            $table->string('label');
            $table->text('command');
            $table->string('status', 20)->default('pending');
            $table->text('output')->nullable();
            $table->integer('exit_code')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('ran_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
        });

        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_token_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10);
            $table->string('path');
            $table->unsignedSmallInteger('status');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['created_at']);
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            $table->json('allowed_ips')->nullable()->after('abilities');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->string('company_name')->nullable();
            $table->string('support_email')->nullable();
            $table->string('brand_color', 7)->nullable();
            $table->string('panel_domain')->nullable();
            $table->string('ns1')->nullable();
            $table->string('ns2')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('panel_domain');
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('is_reseller')->default(false)->after('notes');
            $table->unsignedInteger('max_accounts')->nullable()->after('max_disk_mb');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['is_reseller', 'max_accounts']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['panel_domain']);
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'company_name',
                'support_email',
                'brand_color',
                'panel_domain',
                'ns1',
                'ns2',
            ]);
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropColumn('allowed_ips');
        });

        Schema::dropIfExists('api_request_logs');
        Schema::dropIfExists('host_tasks');
        Schema::dropIfExists('usage_snapshots');
        Schema::dropIfExists('cron_jobs');
        Schema::dropIfExists('app_installs');
        Schema::dropIfExists('ssl_certificates');
        Schema::dropIfExists('dns_records');
        Schema::dropIfExists('dns_zones');
    }
};
