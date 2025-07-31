<!--
//
// namespace Database\Seeders;
//
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
// use Illuminate\Database\Seeder;
// use App\Models\Feature;
// use App\Models\SubscriptionPlan;
//
// class FeatureSeeder extends Seeder
// {
    // public function run(): void
    // {
        // $features = [
            // ['name' => 'Insurance Integration', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
            // ['name' => 'Billing & Payments', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
            // ['name' => 'Dynamic Consent Forms', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
            // ['name' => 'SMS Portal', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
            // ['name' => 'Customized SMS Reminders', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'Customized Price Lists', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'Packages Management', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'WhatsApp API Integration', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'User Management (Unlimited)', 'plans' => ['PREMIUM']],
            // ['name' => 'Reports & Logs', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'Queue System', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'Inventory Management', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'Coupon Redeem', 'plans' => ['PREMIUM']],
            // ['name' => 'Loyalty Programs', 'plans' => ['PREMIUM']],
            // ['name' => 'Patient Feedback', 'plans' => ['PREMIUM']],
            // ['name' => 'Appointments', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
            // ['name' => 'Patient Medical Records', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'Medical Treatment Specialties', 'plans' => ['PRO', 'PREMIUM']],
            // ['name' => 'CPT, HCPCS Standards', 'plans' => ['PREMIUM']],
            // ['name' => 'Pharmacy Management', 'plans' => ['PREMIUM']],
            // ['name' => 'Laboratory Management', 'plans' => ['PREMIUM']],
            // ['name' => 'HR Management', 'plans' => ['PREMIUM']],
            // ['name' => 'Accounting', 'plans' => ['PREMIUM']],
            // ['name' => 'Support Tickets', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
            // ['name' => 'Local Data Backup', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
            // ['name' => 'Integrated Payment Link', 'plans' => ['PLUS', 'PRO', 'PREMIUM']],
        // ];
//
        // foreach ($features as $item) {
            // $feature = Feature::create([
                // 'name' => $item['name'],
                // 'description' => $item['name'], // Optional: You can add real descriptions
            // ]);
//
            // foreach ($item['plans'] as $planName) {
                // $plan = SubscriptionPlan::where('name', $planName)->first();
                // if ($plan) {
                    // dump("Attaching feature to plan: {$plan->name} (ID: {$plan->id})");
                    // $feature->subscriptionPlans()->attach($plan->id);
                // }
            // }
        // }
    // }
// }
