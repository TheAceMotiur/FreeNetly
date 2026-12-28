<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Add the Free hosting plan (1 GB disk, no email) on existing sites.
     */
    public function up(): void
    {
        if (DB::table('hosting_plans')->where('name', 'Free')->exists()) {
            return;
        }

        DB::table('hosting_plans')->insert([
            'name' => 'Free',
            'tagline' => 'For learning and small projects.',
            'price' => 0,
            'features' => json_encode([
                '1 website',
                '1 GB NVMe storage',
                'Free SSL certificate',
                'No email accounts',
            ]),
            'whm_package' => 'free',
            'polar_product_id' => null,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('hosting_plans')->where('name', 'Free')->where('price', 0)->delete();
    }
};
