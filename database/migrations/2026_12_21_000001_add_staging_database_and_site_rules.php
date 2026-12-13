<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->string('staging_database', 25)->nullable()->after('staging_source_id');
            $table->string('source_database', 25)->nullable()->after('staging_database');
            $table->string('last_push_backup', 160)->nullable()->after('source_database');
            $table->string('last_push_db_dump', 160)->nullable()->after('last_push_backup');
            $table->timestamp('last_push_at')->nullable()->after('last_push_db_dump');
        });

        Schema::create('site_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('path', 190)->default('/');
            $table->string('target', 255)->default('');
            $table->unsignedSmallInteger('code')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_rules');

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn([
                'staging_database', 'source_database', 'last_push_backup',
                'last_push_db_dump', 'last_push_at',
            ]);
        });
    }
};
