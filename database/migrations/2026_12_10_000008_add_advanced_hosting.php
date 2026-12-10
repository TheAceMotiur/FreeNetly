<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, string $column, Closure $definition): void {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $definition($blueprint));
            }
        };

        $add('users', 'shell_enabled', fn (Blueprint $table) => $table->boolean('shell_enabled')->default(true));

        $siteColumns = [
            'runtime' => fn (Blueprint $table) => $table->string('runtime', 16)->default('php'),
            'runtime_version' => fn (Blueprint $table) => $table->string('runtime_version', 32)->nullable(),
            'app_port' => fn (Blueprint $table) => $table->unsignedInteger('app_port')->nullable(),
            'app_root' => fn (Blueprint $table) => $table->string('app_root')->nullable(),
            'app_command' => fn (Blueprint $table) => $table->text('app_command')->nullable(),
            'env' => fn (Blueprint $table) => $table->json('env')->nullable(),
            'git_repo' => fn (Blueprint $table) => $table->string('git_repo')->nullable(),
            'git_branch' => fn (Blueprint $table) => $table->string('git_branch')->default('main'),
            'git_webhook_secret' => fn (Blueprint $table) => $table->string('git_webhook_secret', 64)->nullable(),
            'waf_enabled' => fn (Blueprint $table) => $table->boolean('waf_enabled')->default(false),
            'hotlink_protection' => fn (Blueprint $table) => $table->boolean('hotlink_protection')->default(false),
            'dir_auth' => fn (Blueprint $table) => $table->json('dir_auth')->nullable(),
            'php_extensions' => fn (Blueprint $table) => $table->json('php_extensions')->nullable(),
            'ipv6' => fn (Blueprint $table) => $table->string('ipv6', 45)->nullable(),
            'dedicated_ip' => fn (Blueprint $table) => $table->string('dedicated_ip', 45)->nullable(),
            'staging_of' => fn (Blueprint $table) => $table->foreignId('staging_of')->nullable()->constrained('websites')->nullOnDelete(),
            'wp_auto_update' => fn (Blueprint $table) => $table->boolean('wp_auto_update')->default(false),
            'cache_enabled' => fn (Blueprint $table) => $table->boolean('cache_enabled')->default(false),
        ];

        foreach ($siteColumns as $column => $definition) {
            $add('websites', $column, $definition);
        }

        $mailColumns = [
            'disk_used_mb' => fn (Blueprint $table) => $table->unsignedInteger('disk_used_mb')->default(0),
            'usage_checked_at' => fn (Blueprint $table) => $table->timestamp('usage_checked_at')->nullable(),
            'quota_warned_at' => fn (Blueprint $table) => $table->timestamp('quota_warned_at')->nullable(),
            'daily_send_limit' => fn (Blueprint $table) => $table->unsignedInteger('daily_send_limit')->nullable(),
        ];

        foreach ($mailColumns as $column => $definition) {
            $add('mail_accounts', $column, $definition);
        }

        $add('database_instances', 'dump_path', fn (Blueprint $table) => $table->string('dump_path')->nullable());
        $add('database_instances', 'dump_at', fn (Blueprint $table) => $table->timestamp('dump_at')->nullable());
        $add('dns_zones', 'axfr_allow', fn (Blueprint $table) => $table->json('axfr_allow')->nullable());
        $add('dns_zones', 'template', fn (Blueprint $table) => $table->string('template')->nullable());
        $add('dns_zones', 'signed_at', fn (Blueprint $table) => $table->timestamp('signed_at')->nullable());
        $add('servers', 'roles', fn (Blueprint $table) => $table->json('roles')->nullable());
        $add('servers', 'last_seen_at', fn (Blueprint $table) => $table->timestamp('last_seen_at')->nullable());
        $add('servers', 'capacity', fn (Blueprint $table) => $table->json('capacity')->nullable());
        $add('servers', 'worker_installed_at', fn (Blueprint $table) => $table->timestamp('worker_installed_at')->nullable());
        $add('api_tokens', 'sandbox', fn (Blueprint $table) => $table->boolean('sandbox')->default(false));

        if (! Schema::hasTable('database_users')) {
            Schema::create('database_users', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('database_id')->constrained('database_instances')->cascadeOnDelete();
                $table->string('username');
                $table->string('host', 64)->default('localhost');
                $table->json('privileges')->nullable();
                $table->text('password');
                $table->timestamps();
                $table->unique(['database_id', 'username', 'host']);
            });
        }

        if (! Schema::hasTable('git_deployments')) {
            Schema::create('git_deployments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('commit', 64)->nullable();
                $table->string('branch', 64)->default('main');
                $table->string('status', 16)->default('pending');
                $table->text('output')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('resource_samples')) {
            Schema::create('resource_samples', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
                $table->decimal('cpu_percent', 6, 2)->default(0);
                $table->unsignedInteger('memory_mb')->default(0);
                $table->unsignedInteger('disk_mb')->default(0);
                $table->unsignedInteger('io_kb')->default(0);
                $table->timestamp('sampled_at');
                $table->index(['website_id', 'sampled_at']);
            });
        }

        if (! Schema::hasTable('alerts')) {
            Schema::create('alerts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('kind', 40);
                $table->string('level', 16)->default('info');
                $table->string('message', 500);
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'read_at']);
            });
        }

        if (! Schema::hasTable('ssh_keys')) {
            Schema::create('ssh_keys', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->text('public_key');
                $table->string('fingerprint', 128);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('number', 32)->unique();
                $table->string('currency', 3)->default('USD');
                $table->unsignedInteger('amount_cents');
                $table->string('status', 16)->default('open');
                $table->json('lines')->nullable();
                $table->timestamp('due_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('backup_targets')) {
            Schema::create('backup_targets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('kind', 20);
                $table->text('config');
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('idempotency_keys')) {
            Schema::create('idempotency_keys', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('api_token_id')->nullable()->constrained('api_tokens')->cascadeOnDelete();
                $table->string('key', 190);
                $table->unsignedSmallInteger('status');
                $table->longText('response')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['api_token_id', 'key']);
            });
        }

        if (! Schema::hasTable('security_scans')) {
            Schema::create('security_scans', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->string('kind', 20);
                $table->string('status', 16)->default('done');
                $table->json('findings')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('security_scans');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('backup_targets');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('ssh_keys');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('resource_samples');
        Schema::dropIfExists('git_deployments');
        Schema::dropIfExists('database_users');

        Schema::table('api_tokens', fn (Blueprint $table) => $table->dropColumn('sandbox'));
        Schema::table('servers', fn (Blueprint $table) => $table->dropColumn(['roles', 'last_seen_at', 'capacity', 'worker_installed_at']));
        Schema::table('dns_zones', fn (Blueprint $table) => $table->dropColumn(['axfr_allow', 'template', 'signed_at']));
        Schema::table('database_instances', fn (Blueprint $table) => $table->dropColumn(['dump_path', 'dump_at']));
        Schema::table('mail_accounts', fn (Blueprint $table) => $table->dropColumn(['disk_used_mb', 'usage_checked_at', 'quota_warned_at', 'daily_send_limit']));
        Schema::table('websites', fn (Blueprint $table) => $table->dropConstrainedForeignId('staging_of'));
        Schema::table('websites', fn (Blueprint $table) => $table->dropColumn([
            'runtime', 'runtime_version', 'app_port', 'app_root', 'app_command', 'env',
            'git_repo', 'git_branch', 'git_webhook_secret', 'waf_enabled', 'hotlink_protection',
            'dir_auth', 'php_extensions', 'ipv6', 'dedicated_ip', 'wp_auto_update', 'cache_enabled',
        ]));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('shell_enabled'));
    }
};
