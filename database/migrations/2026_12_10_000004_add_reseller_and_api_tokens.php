<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 32)->nullable()->after('email');
            $table->unsignedBigInteger('parent_id')->nullable()->after('plan_id');
            $table->unsignedInteger('max_accounts')->nullable()->after('parent_id');

            $table->index('parent_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('username');
        });

        $this->fillUsernames();

        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->json('abilities');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropIndex(['parent_id']);
            $table->dropColumn(['username', 'parent_id', 'max_accounts']);
        });
    }

    /**
     * Every account gets a stable login name, like a cPanel user.
     */
    private function fillUsernames(): void
    {
        $rows = DB::table('users')->orderBy('id')->get(['id', 'email']);

        foreach ($rows as $row) {
            $local = strstr((string) $row->email, '@', true);
            $base = substr(preg_replace('/[^a-z0-9]/', '', strtolower($local ?: 'user')) ?: 'user', 0, 20);
            $candidate = $base;
            $suffix = 1;

            while (DB::table('users')->where('username', $candidate)->exists()) {
                $candidate = substr($base, 0, 18).$suffix;
                $suffix++;
            }

            DB::table('users')->where('id', $row->id)->update(['username' => $candidate]);
        }
    }
};
