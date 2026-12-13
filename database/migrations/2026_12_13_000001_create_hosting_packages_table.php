<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hosting_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('disk_mb')->default(1024);
            $table->unsignedInteger('bandwidth_mb')->default(51200);
            $table->unsignedSmallInteger('ftp_accounts')->default(3);
            $table->unsignedSmallInteger('mysql_databases')->default(5);
            $table->unsignedSmallInteger('addon_domains')->default(5);
            $table->unsignedSmallInteger('parked_domains')->default(6);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        DB::table('hosting_packages')->insert([
            'name' => 'Default',
            'disk_mb' => 1024,
            'bandwidth_mb' => 51200,
            'ftp_accounts' => 3,
            'mysql_databases' => 5,
            'addon_domains' => 5,
            'parked_domains' => 6,
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('hosting_packages');
    }
};
