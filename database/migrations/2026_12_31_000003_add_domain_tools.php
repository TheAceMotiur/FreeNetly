<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subdomains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('prefix', 63);
            $table->string('domain', 253)->unique();
            $table->string('root', 190);
            $table->foreignId('dns_record_id')->nullable()->constrained('dns_records')->nullOnDelete();
            $table->timestamps();

            $table->unique(['website_id', 'prefix']);
        });

        Schema::table('dns_zones', function (Blueprint $table) {
            $table->boolean('dnssec_enabled')->default(false)->after('serial');
            $table->text('dnssec_ds')->nullable()->after('dnssec_enabled');
            $table->timestamp('dnssec_checked_at')->nullable()->after('dnssec_ds');
        });
    }

    public function down(): void
    {
        Schema::table('dns_zones', function (Blueprint $table) {
            $table->dropColumn(['dnssec_enabled', 'dnssec_ds', 'dnssec_checked_at']);
        });

        Schema::dropIfExists('subdomains');
    }
};
