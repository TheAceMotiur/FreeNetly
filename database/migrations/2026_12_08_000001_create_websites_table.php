<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('websites', function (Blueprint $table) {
            $table->id();
            $table->string('domain')->unique();
            $table->string('engine')->default('nginx');
            $table->string('document_root');
            $table->string('php_version')->default('8.4');
            $table->unsignedInteger('port')->default(80);
            $table->boolean('ssl_enabled')->default(true);
            $table->boolean('force_https')->default(true);
            $table->boolean('gzip_enabled')->default(true);
            $table->string('status')->default('active');
            $table->string('owner')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('engine');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('websites');
    }
};
