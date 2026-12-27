<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->timestamp('registrar_synced_at')->nullable();
        });

        Schema::create('monitors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url', 500);
            $table->foreignId('component_id')->nullable()->constrained('status_components')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->string('status')->default('unknown'); // unknown | up | down
            $table->timestamp('last_checked_at')->nullable();
            $table->integer('last_status_code')->nullable();
            $table->string('last_error')->nullable();
            $table->integer('last_response_ms')->nullable();
            $table->integer('consecutive_failures')->default(0);
            $table->foreignId('incident_id')->nullable()->constrained('status_incidents')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitors');

        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn('registrar_synced_at');
        });
    }
};
