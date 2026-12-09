<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_instances', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('engine')->default('mysql');
            $table->string('username');
            $table->text('password');
            $table->string('charset')->default('utf8mb4');
            $table->unsignedInteger('size_mb')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();

            $table->index('engine');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_instances');
    }
};
