<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stack_installs', function (Blueprint $table) {
            $table->id();
            $table->string('stack');
            $table->string('method');
            $table->string('mode')->default('install');
            $table->string('status')->default('running');
            $table->json('components');
            $table->json('php_versions');
            $table->json('steps');
            $table->json('website_snapshot')->nullable();
            $table->unsignedInteger('converted')->default(0);
            $table->unsignedInteger('realigned')->default(0);
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stack_installs');
    }
};
