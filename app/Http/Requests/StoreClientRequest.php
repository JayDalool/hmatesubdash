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

    // "The database host field …" rather than "The db host field …". Name and location read well as they are.
    public function attributes(): array
    {
        return [
            'db_host' => 'database host',
            'db_port' => 'database port',
            'db_name' => 'database name',
            'db_username' => 'database username',
            'db_password' => 'database password',
        ];
    }
}
