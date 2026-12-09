<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stack_installs', function (Blueprint $table) {
            $table->unsignedTinyInteger('progress')->default(0)->after('status');
            $table->string('stage')->nullable()->after('progress');
            $table->boolean('host_applied')->default(false)->after('stage');
            $table->timestamp('started_at')->nullable()->after('host_applied');
            $table->timestamp('finished_at')->nullable()->after('started_at');
        });
    }

    public function down(): void
    {
        Schema::table('stack_installs', function (Blueprint $table) {
            $table->dropColumn(['progress', 'stage', 'host_applied', 'started_at', 'finished_at']);
        });
    }
};
