<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ftp_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('home_directory');
            $table->string('protocol')->default('ftps');
            $table->unsignedInteger('quota_mb')->default(2048);
            $table->text('password');
            $table->string('status')->default('active');
            $table->timestamps();

            $table->index('protocol');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ftp_accounts');
    }
};
