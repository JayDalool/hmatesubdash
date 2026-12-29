<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Product;
use App\Models\SubscriptionPlan;

class SubscriptionPlanSeeder extends Seeder
{
    public function run()
    {
        // Arrays: SubscriptionPlan casts features to JSON itself.
        $plans = [
            [
                'name' => 'PLUS',
                'price' => 499,
                'duration_days' => 30,
                'features' => [
                    'Appointments (Doctors / Rooms)',
                    'Patient Medical Records',
                    'Medical Treatment Specialties',
                    'Patient Administration',
                    'CPT, HCPCS Standards',
                    'Insurance Integration',
                    'Billing & Payments',
                ],
            ],
            [
                'name' => 'PRO',
                'price' => 999,
                'duration_days' => 30,
                'features' => [
                    'All PLUS Features',
                    'Pharmacy Management',
                    'Laboratory Management',
                    'HR Management',
                    'Accounting',
                    'Dynamic Consent Forms',
                    'SMS Portal',
                    'Customized SMS Reminders',
                ],
            ],
            [
                'name' => 'PREMIUM',
                'price' => 1499,
                'duration_days' => 30,
                'features' => [
                    'All PRO Features',
                    'Customized Price Lists',
                    'Packages Management',
                    'WhatsApp API Integration',
                    'User Management (Unlimited)',
                    'Reports & Logs',
                    'Queue System',
                    'Inventory Management',
                    'Coupon Redeem',
                    'Loyalty Programs',
                    'Patient Feedback',
                    'Support Tickets',
                    'Local Data Backup',
                    'Integrated Payment Link',
                ],
            ],
        ];

        // These are the H-Mate plans.
        $hmate = Product::firstOrCreate(['code' => 'HMATE'], ['name' => 'H-Mate', 'is_active' => true]);

        foreach ($plans as $plan) {
            SubscriptionPlan::create($plan + ['product_id' => $hmate->id]);
        }
    }
}
