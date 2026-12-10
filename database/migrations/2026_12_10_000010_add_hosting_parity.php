<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The hosting parity batch: redirects, error pages, remote SQL hosts, mail
 * migration and quarantine, antivirus, WordPress inventory and transfers.
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, string $column, Closure $definition): void {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $definition($blueprint));
            }
        };

        $add('websites', 'admin_allow_ips', fn (Blueprint $table) => $table->json('admin_allow_ips')->nullable());
        $add('websites', 'modsecurity', fn (Blueprint $table) => $table->boolean('modsecurity')->default(false));
        $add('websites', 'throttle_kbps', fn (Blueprint $table) => $table->unsignedInteger('throttle_kbps')->nullable());

        $add('mail_accounts', 'spam_score', fn (Blueprint $table) => $table->unsignedSmallInteger('spam_score')->default(5));

        $add('dns_zones', 'ttl', fn (Blueprint $table) => $table->unsignedInteger('ttl')->default(3600));
        $add('plans', 'price_cents', fn (Blueprint $table) => $table->unsignedInteger('price_cents')->default(0));

        if (! Schema::hasTable('website_redirects')) {
            Schema::create('website_redirects', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->string('from_path', 190);
                $table->string('to_url', 500);
                $table->unsignedSmallInteger('status_code')->default(301);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->unique(['website_id', 'from_path']);
            });
        }

        if (! Schema::hasTable('error_pages')) {
            Schema::create('error_pages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('status_code');
                $table->text('body');
                $table->timestamps();
                $table->unique(['website_id', 'status_code']);
            });
        }

        if (! Schema::hasTable('remote_mysql_hosts')) {
            Schema::create('remote_mysql_hosts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('host', 45);
                $table->string('note', 120)->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'host']);
            });
        }

        if (! Schema::hasTable('mail_migrations')) {
            Schema::create('mail_migrations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('mail_account_id')->nullable()->constrained('mail_accounts')->nullOnDelete();
                $table->string('source_host', 190);
                $table->unsignedSmallInteger('source_port')->default(993);
                $table->string('source_user', 190);
                $table->text('source_password')->nullable();
                $table->string('status', 16)->default('queued');
                $table->unsignedInteger('messages')->default(0);
                $table->text('log')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mail_quarantine')) {
            Schema::create('mail_quarantine', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('mail_account_id')->constrained('mail_accounts')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('path', 500)->nullable();
                $table->string('sender', 190)->nullable();
                $table->string('subject', 190)->nullable();
                $table->unsignedSmallInteger('score')->default(0);
                $table->unsignedBigInteger('size_bytes')->default(0);
                $table->string('status', 16)->default('held');
                $table->timestamp('created_at')->nullable();
                $table->index(['mail_account_id', 'status']);
            });
        }

        if (! Schema::hasTable('antivirus_scans')) {
            Schema::create('antivirus_scans', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('mail_account_id')->nullable()->constrained('mail_accounts')->cascadeOnDelete();
                $table->string('kind', 16)->default('site');
                $table->string('status', 16)->default('queued');
                $table->unsignedInteger('infected')->default(0);
                $table->text('report')->nullable();
                $table->timestamp('scanned_at')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('wordpress_audits')) {
            Schema::create('wordpress_audits', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('website_id')->constrained()->cascadeOnDelete();
                $table->string('core_version', 20)->nullable();
                $table->json('plugins')->nullable();
                $table->json('themes')->nullable();
                $table->json('issues')->nullable();
                $table->string('status', 16)->default('queued');
                $table->timestamp('checked_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['website_id', 'checked_at']);
            });
        }

        if (! Schema::hasTable('account_transfers')) {
            Schema::create('account_transfers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('from_server_id')->nullable()->constrained('servers')->nullOnDelete();
                $table->foreignId('to_server_id')->nullable()->constrained('servers')->nullOnDelete();
                $table->string('mode', 16)->default('live');
                $table->json('parts')->nullable();
                $table->json('manifest')->nullable();
                $table->string('status', 16)->default('queued');
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_transfers');
        Schema::dropIfExists('wordpress_audits');
        Schema::dropIfExists('antivirus_scans');
        Schema::dropIfExists('mail_quarantine');
        Schema::dropIfExists('mail_migrations');
        Schema::dropIfExists('remote_mysql_hosts');
        Schema::dropIfExists('error_pages');
        Schema::dropIfExists('website_redirects');

        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('price_cents'));
        Schema::table('dns_zones', fn (Blueprint $table) => $table->dropColumn('ttl'));
        Schema::table('mail_accounts', fn (Blueprint $table) => $table->dropColumn('spam_score'));
        Schema::table('websites', fn (Blueprint $table) => $table->dropColumn(['admin_allow_ips', 'modsecurity', 'throttle_kbps']));
    }
};
