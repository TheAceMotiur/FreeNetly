<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_remote_hosts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('managed_database_id')->constrained('managed_databases')->cascadeOnDelete();
            $table->string('host', 255);
            $table->timestamps();
            $table->unique(['managed_database_id', 'host']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_remote_hosts');
    }
};
