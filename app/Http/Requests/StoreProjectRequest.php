<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The key is part of every issue URL and issue key ("API-12"),
            // so it is restricted to a short, URL-safe, uppercase format.
            'key' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9]{1,9}\z/', 'unique:projects,key'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.regex' => 'The key must be 2-10 uppercase letters or digits and start with a letter.',
        ];
    }
}
