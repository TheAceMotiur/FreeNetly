<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->unsignedTinyInteger('usage_alert_level')->default(0);
            $table->timestamp('usage_alerted_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('two_factor_login')->default(false);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable();
        });

        Schema::table('abandoned_carts', function (Blueprint $table) {
            $table->timestamp('restored_at')->nullable();
            $table->timestamp('converted_at')->nullable();
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->json('changes')->nullable();
        });

        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('ticket_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('offer_views', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_views');
        Schema::dropIfExists('ticket_feedback');
        Schema::dropIfExists('addons');

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('changes');
        });

        Schema::table('abandoned_carts', function (Blueprint $table) {
            $table->dropColumn(['restored_at', 'converted_at']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('two_factor_login');
        });

        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->dropColumn(['usage_alert_level', 'usage_alerted_at']);
        });
    }
};
