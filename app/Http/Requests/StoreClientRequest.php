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

            // Subscriptions are set on the client's Subscription tab, not here.
        ];
    }
}
