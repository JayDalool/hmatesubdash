<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'location' => 'required|string|max:255',

            // DB credentials
            'db_host' => 'nullable|string|max:255',
            'db_port' => 'nullable|numeric',
            'db_name' => 'nullable|string|max:255',
            'db_username' => 'nullable|string|max:255',
            'db_password' => 'nullable|string|max:255',
            'link' => 'nullable|url',

            // Subscription info
            'subscription_plan_id' => 'nullable|exists:subscription_plans,id',
            'subscription_start_date' => 'nullable|date',
            'subscription_end_date' => 'nullable|date|after_or_equal:subscription_start_date',
            'renewal_date' => 'nullable|date',
            'price_per_month' => 'nullable|numeric',
            'amount_paid' => 'nullable|numeric',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'term' => 'nullable|string|in:monthly,annual',
            'is_suspended' => 'nullable|boolean',

            // Optional features
            'suspended_features' => 'nullable|array',
            'suspended_features.*' => 'integer|exists:features,id',
        ];
    }
}
