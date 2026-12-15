<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_protections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('spam_score')->default(5);
            $table->boolean('virus_filter')->default(true);
            $table->timestamps();
        });

        Schema::create('mail_filter_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->string('value', 190);
            $table->timestamps();
        });

        Schema::table('mailboxes', function (Blueprint $table) {
            $table->boolean('autoresponder_enabled')->default(false)->after('active');
            $table->string('autoresponder_subject', 190)->nullable()->after('autoresponder_enabled');
            $table->text('autoresponder_body')->nullable()->after('autoresponder_subject');
            $table->date('autoresponder_until')->nullable()->after('autoresponder_body');
        });

        Schema::table('websites', function (Blueprint $table) {
            $table->boolean('waf_enabled')->default(false)->after('force_https');
            $table->timestamp('last_scan_at')->nullable()->after('waf_enabled');
            $table->boolean('last_scan_ok')->nullable()->after('last_scan_at');
            $table->text('last_scan_result')->nullable()->after('last_scan_ok');
        });

        Schema::create('usage_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedBigInteger('disk_mb')->default(0);
            $table->unsignedBigInteger('bandwidth_mb')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'day']);
        });

        Schema::create('backup_remote_targets', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 20)->default('s3');
            $table->string('bucket', 190);
            $table->string('region', 80)->nullable();
            $table->string('endpoint', 190)->nullable();
            $table->string('access_key', 190);
            $table->text('secret_key');
            $table->string('path', 190)->default('freenetly/backups');
            $table->boolean('enabled')->default(true);
            $table->string('last_status', 20)->nullable();
            $table->string('last_message', 500)->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_remote_targets');
        Schema::dropIfExists('usage_snapshots');

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn(['waf_enabled', 'last_scan_at', 'last_scan_ok', 'last_scan_result']);
        });

        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn(['autoresponder_enabled', 'autoresponder_subject', 'autoresponder_body', 'autoresponder_until']);
        });

        Schema::dropIfExists('mail_filter_rules');
        Schema::dropIfExists('mail_protections');
        Schema::dropIfExists('panel_settings');
    }
};
