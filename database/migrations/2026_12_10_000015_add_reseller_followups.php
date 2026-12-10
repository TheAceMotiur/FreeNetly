<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last reseller follow-ups: a preview address before the DNS switch, a
 * maintenance switch per site and one uptime record per check.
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

        $add('websites', 'preview_token', fn (Blueprint $table) => $table->string('preview_token', 40)->nullable()->unique());
        $add('websites', 'maintenance_at', fn (Blueprint $table) => $table->timestamp('maintenance_at')->nullable());
        $add('websites', 'maintenance_note', fn (Blueprint $table) => $table->string('maintenance_note', 255)->nullable());
        $add('websites', 'maintenance_ips', fn (Blueprint $table) => $table->json('maintenance_ips')->nullable());

        if (! Schema::hasTable('site_uptime_checks')) {
            Schema::create('site_uptime_checks', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('website_id')->index();
                $table->timestamp('checked_at')->index();
                $table->boolean('ok')->default(false);
                $table->unsignedSmallInteger('status_code')->nullable();
                $table->unsignedInteger('response_ms')->nullable();
                $table->string('error', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_uptime_checks');

        Schema::table('websites', function (Blueprint $table): void {
            $table->dropColumn(['preview_token', 'maintenance_at', 'maintenance_note', 'maintenance_ips']);
        });
    }
};
