<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules()
    {
        return [
            'name' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'subscription_plan_id' => 'nullable|exists:subscription_plans,id',
            'reminder_days_before' => 'nullable|integer|min:0',
            'suspended_features' => 'nullable|array',
            'suspended_features.*' => 'integer|exists:features,id',
        ];
    }

}
