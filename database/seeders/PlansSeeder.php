<?php

namespace Database\Seeders;

use App\Models\HostingPlan;
use Illuminate\Database\Seeder;

class PlansSeeder extends Seeder
{
    /**
     * Seed the default hosting plans.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Free',
                'tagline' => 'For learning and small projects.',
                'price' => 0,
                'features' => [
                    '1 website',
                    '1 GB NVMe storage',
                    'Free SSL certificate',
                    'No email accounts',
                ],
                'whm_package' => 'free',
                'is_active' => true,
                'sort_order' => 0,
            ],
            [
                'name' => 'Starter',
                'tagline' => 'For a first site or a side project.',
                'price' => 4.99,
                'features' => [
                    '1 website',
                    '10 GB NVMe storage',
                    'Free SSL certificate',
                    'Daily backups',
                    '1 email account',
                ],
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Pro',
                'tagline' => 'For growing sites and small shops.',
                'price' => 12.99,
                'features' => [
                    '10 websites',
                    '100 GB NVMe storage',
                    'Free SSL certificates',
                    'Daily backups with one-click restore',
                    'Global CDN',
                    '10 email accounts',
                    'Free domain for the first year',
                ],
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Scale',
                'tagline' => 'For agencies and busy apps.',
                'price' => 29.99,
                'features' => [
                    'Unlimited websites',
                    '300 GB NVMe storage',
                    'Free SSL certificates',
                    'Hourly backups',
                    'Global CDN',
                    'Unlimited email accounts',
                    '2 free domains for the first year',
                    'Priority 24/7 support',
                ],
                'is_active' => true,
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            HostingPlan::updateOrCreate(['name' => $plan['name']], $plan);
        }
    }
}
