<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // hosting | domain
            $table->foreignId('hosting_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_name');
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('pending')->index(); // pending | active | cancelled
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
