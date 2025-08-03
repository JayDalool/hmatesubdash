<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'subscription_plan_id' => 'nullable|exists:subscription_plans,id',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'term' => 'nullable|string|in:monthly,annual',
            'is_suspended' => 'nullable|boolean',
            'reminder_days_before' => 'nullable|integer|min:0',
            'suspended_features' => 'nullable|array',
            'suspended_features.*' => 'integer|exists:features,id',
        ];
    }


}
