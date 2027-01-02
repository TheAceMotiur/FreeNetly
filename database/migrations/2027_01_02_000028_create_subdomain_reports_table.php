<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subdomain_reports', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 253)->index();
            $table->string('reason', 32);
            $table->text('details')->nullable();
            $table->string('reporter_email', 190)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('status', 16)->default('open')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subdomain_reports');
    }
};
