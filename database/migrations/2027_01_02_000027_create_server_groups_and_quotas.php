<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->unsignedInteger('max_accounts')->nullable(); // null or 0 = no quota
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_group_id')->nullable()->constrained('server_groups')->nullOnDelete();
            $table->string('name');
            $table->string('driver')->default('freenetly'); // freenetly | whm
            $table->string('base_url');
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->text('token')->nullable();
            $table->boolean('insecure')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('priority')->default(0);
            $table->unsignedInteger('max_accounts')->nullable(); // null or 0 = no quota
            $table->text('notes')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->nullable();
            $table->text('last_check_message')->nullable();
            $table->timestamps();
        });

        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->foreignId('server_group_id')->nullable()->after('whm_package')->constrained('server_groups')->nullOnDelete();
        });

        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->dropUnique('hosting_accounts_remote_id_unique');
            $table->index('remote_id');
            $table->foreignId('server_id')->nullable()->after('user_id')->constrained('servers')->nullOnDelete();
            $table->unique(['server_id', 'remote_id']);
        });

        Schema::table('whm_packages', function (Blueprint $table) {
            $table->dropUnique('whm_packages_name_unique');
            $table->foreignId('server_id')->nullable()->after('id')->constrained('servers')->nullOnDelete();
            $table->unique(['server_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('whm_packages', function (Blueprint $table) {
            $table->dropUnique(['server_id', 'name']);
            $table->dropConstrainedForeignId('server_id');
            $table->unique('name');
        });

        Schema::table('hosting_accounts', function (Blueprint $table) {
            $table->dropUnique(['server_id', 'remote_id']);
            $table->dropConstrainedForeignId('server_id');
            $table->dropIndex(['remote_id']);
            $table->unique('remote_id');
        });

        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('server_group_id');
        });

        Schema::dropIfExists('servers');
        Schema::dropIfExists('server_groups');
    }
};
