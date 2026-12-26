<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->string('whm_package')->nullable()->after('features');
            $table->string('polar_product_id')->nullable()->after('whm_package');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('polar_checkout_id')->nullable()->after('payment_reference');
        });

        Schema::create('whm_packages', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id')->index();
            $table->string('name')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whm_packages');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('polar_checkout_id');
        });

        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->dropColumn(['whm_package', 'polar_product_id']);
        });
    }
};
