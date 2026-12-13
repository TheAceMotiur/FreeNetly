<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->string('system_user', 32)->nullable()->after('document_root');
            $table->string('php_version', 10)->default('8.3')->after('system_user');
            $table->boolean('https')->default(false)->after('php_version');
        });
    }

    public function down(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn(['system_user', 'php_version', 'https']);
        });
    }
};
