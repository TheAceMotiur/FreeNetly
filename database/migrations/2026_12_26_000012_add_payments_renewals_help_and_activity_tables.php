<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('payment_method')->nullable()->after('paid_at');
            $table->string('payment_reference')->nullable()->after('payment_method');
            $table->text('payment_note')->nullable()->after('payment_reference');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('renews_at')->nullable()->after('status');
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category')->default('General')->index();
            $table->text('body');
            $table->boolean('is_published')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action')->index();
            $table->string('description', 500);
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('articles');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('renews_at');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'payment_reference', 'payment_note']);
        });
    }
};
