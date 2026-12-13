<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->unsignedInteger('php_memory_mb')->default(256)->after('php_version');
            $table->unsignedInteger('php_max_execution')->default(120)->after('php_memory_mb');
            $table->unsignedInteger('php_upload_mb')->default(64)->after('php_max_execution');
            $table->unsignedInteger('php_max_children')->default(8)->after('php_upload_mb');
            $table->timestamp('bandwidth_blocked_at')->nullable()->after('https');
        });
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn([
                'php_memory_mb',
                'php_max_execution',
                'php_upload_mb',
                'php_max_children',
                'bandwidth_blocked_at',
            ]);
        });
    }
};
