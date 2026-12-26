<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->string('ip')->nullable()->after('package');
            $table->string('theme')->nullable()->after('ip');
            $table->string('disk_used')->nullable()->after('theme');
            $table->string('disk_limit')->nullable()->after('disk_used');
            $table->string('owner')->nullable()->after('disk_limit');
            $table->string('suspend_reason')->nullable()->after('suspended_at');
            $table->timestamp('started_at')->nullable()->after('suspend_reason');
        });
    }

    public function down(): void
    {
        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->dropColumn(['ip', 'theme', 'disk_used', 'disk_limit', 'owner', 'suspend_reason', 'started_at']);
        });
    }
};
