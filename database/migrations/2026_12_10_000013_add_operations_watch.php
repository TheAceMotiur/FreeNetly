<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operations watch: a log of scheduled runs, the result of a test restore,
 * the mail and database part of a backup, the expected size of a mail copy,
 * a blocked sender and the drift check.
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

        if (! Schema::hasTable('panel_events')) {
            Schema::create('panel_events', function (Blueprint $table): void {
                $table->id();
                $table->string('kind', 40)->index();
                $table->string('status', 16)->default('ok');
                $table->text('message')->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('ran_at')->nullable();
                $table->timestamps();
            });
        }

        $add('website_backups', 'files', fn (Blueprint $table) => $table->unsignedInteger('files')->default(0));
        $add('website_backups', 'checked_at', fn (Blueprint $table) => $table->timestamp('checked_at')->nullable());
        $add('website_backups', 'check_status', fn (Blueprint $table) => $table->string('check_status', 16)->nullable());
        $add('website_backups', 'check_result', fn (Blueprint $table) => $table->text('check_result')->nullable());

        $add('websites', 'backup_mail', fn (Blueprint $table) => $table->boolean('backup_mail')->default(false));
        $add('websites', 'backup_database', fn (Blueprint $table) => $table->boolean('backup_database')->default(false));

        $add('mail_migrations', 'expected_messages', fn (Blueprint $table) => $table->unsignedInteger('expected_messages')->default(0));
        $add('mail_migrations', 'resumed_at', fn (Blueprint $table) => $table->timestamp('resumed_at')->nullable());

        $add('mail_accounts', 'send_blocked_at', fn (Blueprint $table) => $table->timestamp('send_blocked_at')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_events');

        Schema::table('mail_accounts', fn (Blueprint $table) => $table->dropColumn('send_blocked_at'));
        Schema::table('mail_migrations', fn (Blueprint $table) => $table->dropColumn(['expected_messages', 'resumed_at']));
        Schema::table('websites', fn (Blueprint $table) => $table->dropColumn(['backup_mail', 'backup_database']));
        Schema::table('website_backups', fn (Blueprint $table) => $table->dropColumn(['files', 'checked_at', 'check_status', 'check_result']));
    }
};
