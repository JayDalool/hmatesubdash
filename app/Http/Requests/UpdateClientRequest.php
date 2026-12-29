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
            // clients.name cannot be empty: as on Add client.
            'name' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
        ];
    }


}
