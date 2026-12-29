<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_tlds', function (Blueprint $table) {
            $table->id();
            $table->string('tld', 64)->unique();
            $table->decimal('registration_cost', 10, 2);
            $table->decimal('renewal_cost', 10, 2)->nullable();
            $table->decimal('transfer_cost', 10, 2)->nullable();
            $table->decimal('price', 10, 2);
            $table->decimal('renewal_price', 10, 2)->nullable();
            $table->decimal('transfer_price', 10, 2)->nullable();
            $table->string('label', 100)->nullable();
            $table->boolean('is_highlight')->default(false);
            $table->unsignedInteger('sort_order')->default(1000);
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_tlds');
    }
};
