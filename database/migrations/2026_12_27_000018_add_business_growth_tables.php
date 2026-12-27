<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('customer')->after('is_admin');
            $table->string('two_factor_code')->nullable();
            $table->timestamp('two_factor_expires_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->string('referral_code', 20)->nullable()->unique();
            $table->unsignedBigInteger('referred_by')->nullable()->index();
            $table->timestamp('referral_rewarded_at')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('polar_subscription_id')->nullable()->index();
            $table->boolean('auto_renew')->default(false);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('tax_rate', 6, 2)->default(0);
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->string('tax_label')->nullable();
            $table->string('credit_note_number')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->unsignedTinyInteger('dunning_stage')->default(0);
        });

        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->boolean('is_internal')->default(false);
        });

        Schema::create('canned_replies', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('article_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('helpful');
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['article_id', 'helpful']);
        });

        Schema::create('kb_searches', function (Blueprint $table) {
            $table->id();
            $table->string('query', 190);
            $table->unsignedInteger('results')->default(0);
            $table->timestamps();
        });

        Schema::create('abandoned_carts', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('email', 190)->index();
            $table->json('cart');
            $table->string('coupon_code', 64)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        // Existing accounts keep working: verified, admins get the admin role,
        // and every user gets a referral code.
        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => DB::raw('created_at')]);

        DB::table('users')->orderBy('id')->chunkById(200, function ($users) {
            foreach ($users as $user) {
                if (blank($user->referral_code)) {
                    do {
                        $code = strtoupper(Str::random(8));
                    } while (DB::table('users')->where('referral_code', $code)->exists());

                    DB::table('users')->where('id', $user->id)->update(['referral_code' => $code]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abandoned_carts');
        Schema::dropIfExists('kb_searches');
        Schema::dropIfExists('article_feedback');
        Schema::dropIfExists('canned_replies');

        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropColumn('is_internal');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['tax_rate', 'tax_amount', 'tax_label', 'credit_note_number', 'credited_at', 'dunning_stage']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['polar_subscription_id', 'auto_renew']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'two_factor_code', 'two_factor_expires_at', 'last_login_at', 'last_login_ip', 'referral_code', 'referred_by', 'referral_rewarded_at']);
        });
    }
};
