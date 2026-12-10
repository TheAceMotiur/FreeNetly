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

        $add('users', 'cancel_at', fn (Blueprint $table) => $table->timestamp('cancel_at')->nullable());
        $add('users', 'max_cpu_percent', fn (Blueprint $table) => $table->unsignedSmallInteger('max_cpu_percent')->nullable());
        $add('users', 'max_memory_mb', fn (Blueprint $table) => $table->unsignedInteger('max_memory_mb')->nullable());
        $add('users', 'max_processes', fn (Blueprint $table) => $table->unsignedSmallInteger('max_processes')->nullable());
        $add('users', 'brand_logo', fn (Blueprint $table) => $table->string('brand_logo')->nullable());

        $siteColumns = [
            'hsts' => fn (Blueprint $table) => $table->boolean('hsts')->default(false),
            'ocsp_stapling' => fn (Blueprint $table) => $table->boolean('ocsp_stapling')->default(true),
            'wildcard_ssl' => fn (Blueprint $table) => $table->boolean('wildcard_ssl')->default(false),
            'app_install_command' => fn (Blueprint $table) => $table->text('app_install_command')->nullable(),
            'app_build_command' => fn (Blueprint $table) => $table->text('app_build_command')->nullable(),
            'app_status' => fn (Blueprint $table) => $table->string('app_status', 16)->default('stopped'),
        ];

        foreach ($siteColumns as $column => $definition) {
            $add('websites', $column, $definition);
        }

        $add('mail_accounts', 'is_catch_all', fn (Blueprint $table) => $table->boolean('is_catch_all')->default(false));
        $add('mail_accounts', 'suspended_reason', fn (Blueprint $table) => $table->string('suspended_reason', 120)->nullable());

        $add('dns_zones', 'dkim_selector', fn (Blueprint $table) => $table->string('dkim_selector', 40)->default('default'));
        $add('dns_zones', 'secondary_ips', fn (Blueprint $table) => $table->json('secondary_ips')->nullable());
        $add('dns_zones', 'dnssec_ds', fn (Blueprint $table) => $table->json('dnssec_ds')->nullable());

        $add('api_tokens', 'scopes', fn (Blueprint $table) => $table->json('scopes')->nullable());
        $add('website_backups', 'manifest', fn (Blueprint $table) => $table->json('manifest')->nullable());

        if (! Schema::hasTable('site_members')) {
            Schema::create('site_members', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('role', 20)->default('developer');
                $table->json('abilities')->nullable();
                $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['website_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 80);
                $table->string('subject_type', 60)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->json('meta')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('cron_runs')) {
            Schema::create('cron_runs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('cron_job_id')->constrained('cron_jobs')->cascadeOnDelete();
                $table->timestamp('started_at');
                $table->timestamp('finished_at')->nullable();
                $table->integer('exit_code')->nullable();
                $table->text('output')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['cron_job_id', 'started_at']);
            });
        }

        if (! Schema::hasTable('deliverability_checks')) {
            Schema::create('deliverability_checks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('score')->default(0);
                $table->string('grade', 2)->default('F');
                $table->json('checks')->nullable();
                $table->string('ptr', 190)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['website_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deliverability_checks');
        Schema::dropIfExists('cron_runs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('site_members');

        Schema::table('website_backups', fn (Blueprint $table) => $table->dropColumn('manifest'));
        Schema::table('api_tokens', fn (Blueprint $table) => $table->dropColumn('scopes'));
        Schema::table('dns_zones', fn (Blueprint $table) => $table->dropColumn(['dkim_selector', 'secondary_ips', 'dnssec_ds']));
        Schema::table('mail_accounts', fn (Blueprint $table) => $table->dropColumn(['is_catch_all', 'suspended_reason']));
        Schema::table('websites', fn (Blueprint $table) => $table->dropColumn([
            'hsts', 'ocsp_stapling', 'wildcard_ssl', 'app_install_command', 'app_build_command', 'app_status',
        ]));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'cancel_at', 'max_cpu_percent', 'max_memory_mb', 'max_processes', 'brand_logo',
        ]));
    }
};
