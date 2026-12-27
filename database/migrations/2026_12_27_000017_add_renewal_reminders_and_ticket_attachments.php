<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->timestamp('renewal_reminded_at')->nullable()->after('expires_at');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('renewal_reminded_at')->nullable()->after('renews_at');
        });

        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->unsignedBigInteger('attachment_size')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn('renewal_reminded_at');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('renewal_reminded_at');
        });

        Schema::table('ticket_messages', function (Blueprint $table) {
            $table->dropColumn(['attachment_path', 'attachment_name', 'attachment_size']);
        });
    }
};
