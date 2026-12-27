<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->json('two_factor_backup_codes')->nullable();
            $table->decimal('credit_balance', 10, 2)->default(0);
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamp('anonymized_at')->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('credit_used', 10, 2)->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('auto_renew_noticed_at')->nullable();
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->string('transfer_status', 30)->nullable();
            $table->timestamp('transfer_requested_at')->nullable();
        });

        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('type', 30)->default('manual');
            $table->string('description', 500);
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('referred_user_id')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });

        Schema::create('refund_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->default('refund');
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->decimal('amount', 10, 2)->nullable();
            $table->text('admin_note')->nullable();
            $table->string('refund_reference', 190)->nullable();
            $table->unsignedBigInteger('processed_by')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        Schema::create('domain_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('domain_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10)->default('in');
            $table->string('domain_name', 190)->index();
            $table->text('auth_code')->nullable();
            $table->string('status', 30)->default('pending');
            $table->string('registrar', 30)->nullable();
            $table->string('registrar_order_id', 190)->nullable();
            $table->text('message')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to_email', 190)->index();
            $table->string('subject', 255)->nullable();
            $table->string('mailable', 190)->nullable();
            $table->string('status', 20)->default('sent');
            $table->text('error')->nullable();
            $table->string('related_type', 190)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->timestamps();
            $table->index(['related_type', 'related_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('domain_transfers');
        Schema::dropIfExists('refund_requests');
        Schema::dropIfExists('credit_transactions');

        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn(['transfer_status', 'transfer_requested_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('auto_renew_noticed_at');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('credit_used');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_confirmed_at',
                'two_factor_backup_codes',
                'credit_balance',
                'deletion_requested_at',
                'anonymized_at',
            ]);
        });
    }
};
