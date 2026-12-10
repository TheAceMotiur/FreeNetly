<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One note is enough per task, so a repeated failure does not mail the
     * account holder again.
     */
    public function up(): void
    {
        Schema::table('host_tasks', function (Blueprint $table): void {
            $table->timestamp('notified_at')->nullable()->after('ran_at');
        });
    }

    public function down(): void
    {
        Schema::table('host_tasks', function (Blueprint $table): void {
            $table->dropColumn('notified_at');
        });
    }
};
