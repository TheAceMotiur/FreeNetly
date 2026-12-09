<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Completion work: certificate state, real bandwidth and inode limits,
     * extra servers for account placement, and the limit notice timestamp.
     */
    public function up(): void
    {
        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('hostname')->unique();
            $table->string('ip')->nullable();
            $table->unsignedInteger('max_accounts')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('server_id')->nullable()->index();
            $table->unsignedInteger('max_bandwidth_mb')->nullable();
            $table->unsignedInteger('max_inodes')->nullable();
            $table->timestamp('limit_notice_at')->nullable();
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('max_bandwidth_mb')->nullable();
            $table->unsignedInteger('max_inodes')->nullable();
        });

        Schema::table('ssl_certificates', function (Blueprint $table) {
            $table->string('cert_path')->nullable();
            $table->timestamp('issued_at')->nullable();
        });

        Schema::table('usage_snapshots', function (Blueprint $table) {
            $table->unsignedBigInteger('cumulative_mb')->default(0);
        });

        Schema::table('host_tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('server_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('host_tasks', function (Blueprint $table) {
            $table->dropColumn('server_id');
        });

        Schema::table('usage_snapshots', function (Blueprint $table) {
            $table->dropColumn('cumulative_mb');
        });

        Schema::table('ssl_certificates', function (Blueprint $table) {
            $table->dropColumn(['cert_path', 'issued_at']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['max_bandwidth_mb', 'max_inodes']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['server_id', 'max_bandwidth_mb', 'max_inodes', 'limit_notice_at']);
        });

        Schema::dropIfExists('servers');
    }
};
