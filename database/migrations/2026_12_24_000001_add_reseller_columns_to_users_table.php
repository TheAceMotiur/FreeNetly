<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('reseller_id')->nullable()->after('domain')
                ->constrained('users')->nullOnDelete();
            $table->boolean('is_reseller')->default(false)->after('reseller_id');
            $table->unsignedSmallInteger('reseller_max_accounts')->nullable()->after('is_reseller');
            $table->unsignedInteger('reseller_disk_mb')->nullable()->after('reseller_max_accounts');
            $table->unsignedInteger('reseller_bandwidth_mb')->nullable()->after('reseller_disk_mb');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['reseller_id']);
            $table->dropColumn([
                'reseller_id',
                'is_reseller',
                'reseller_max_accounts',
                'reseller_disk_mb',
                'reseller_bandwidth_mb',
            ]);
        });
    }
};
