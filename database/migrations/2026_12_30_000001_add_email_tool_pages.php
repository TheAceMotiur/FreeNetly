<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-domain mail routing: local means this server takes the mail.
        Schema::create('mail_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('domain', 253)->unique();
            $table->string('routing', 20)->default('local');
            $table->timestamps();
        });

        Schema::create('mail_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address', 253)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('mail_list_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_list_id')->constrained()->cascadeOnDelete();
            $table->string('member', 253);
            $table->timestamps();
            $table->unique(['mail_list_id', 'member']);
        });

        // A filter with no mailbox is a global filter of the account.
        Schema::create('mail_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mailbox_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('field', 20);
            $table->string('operator', 20);
            $table->string('value', 190);
            $table->string('action', 20);
            $table->string('target', 190)->nullable();
            $table->timestamps();
        });

        // Calendars and contacts that a mailbox shares with another mailbox.
        Schema::create('dav_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('owner_email', 253);
            $table->string('collection', 20)->default('calendar');
            $table->string('grantee', 253);
            $table->string('access', 20)->default('read');
            $table->timestamps();
            $table->unique(['owner_email', 'collection', 'grantee']);
        });

        Schema::table('mailboxes', function (Blueprint $table) {
            $table->boolean('boxtrapper_enabled')->default(false)->after('active');
            $table->text('boxtrapper_senders')->nullable()->after('boxtrapper_enabled');
            // The calendar and contacts password. It is encrypted with APP_KEY.
            $table->text('dav_password')->nullable()->after('webmail_password');
        });
    }

    public function down(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn(['boxtrapper_enabled', 'boxtrapper_senders', 'dav_password']);
        });

        Schema::dropIfExists('dav_shares');
        Schema::dropIfExists('mail_filters');
        Schema::dropIfExists('mail_list_members');
        Schema::dropIfExists('mail_lists');
        Schema::dropIfExists('mail_domains');
    }
};
