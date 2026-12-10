<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A plan may name the DNS records a new site of that plan starts with.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('plans', 'dns_template')) {
            Schema::table('plans', fn (Blueprint $table) => $table->json('dns_template')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('dns_template'));
    }
};
