<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->boolean('is_custom_price')->default(false)->after('sort_order');
            $table->boolean('is_active')->default(true)->after('is_custom_price');
        });
    }

    public function down(): void
    {
        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->dropColumn(['is_custom_price', 'is_active']);
        });
    }
};
