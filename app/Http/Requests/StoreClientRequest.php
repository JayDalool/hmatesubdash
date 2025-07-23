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
            'location' => 'nullable|string|max:255',
            'db_host' => 'required|string|max:255',
            'db_port' => 'required|numeric',
            'db_name' => 'required|string|max:255',
            'db_username' => 'required|string|max:255',
            'db_password' => 'required|string|max:255',
            'subscription_start_date' => 'required|date',
            'subscription_end_date' => 'nullable|date',
            'renewal_date' => 'nullable|date',
            'price_per_month' => 'required|numeric',
        ];
    }

}
