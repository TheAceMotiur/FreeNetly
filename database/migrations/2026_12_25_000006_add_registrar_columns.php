<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('resellerclub_customer_id')->nullable()->after('is_admin');
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->string('registrar')->nullable()->after('status');
            $table->string('registrar_order_id')->nullable()->after('registrar');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('resellerclub_customer_id');
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn(['registrar', 'registrar_order_id']);
        });
    }
};
