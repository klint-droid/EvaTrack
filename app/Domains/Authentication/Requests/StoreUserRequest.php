<?php

namespace App\Domains\Authentication\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Class StoreUserRequest
 *
 * Adheres to Interface Segregation (ISP) and Single Responsibility (SRP).
 * Validates incoming HTTP payloads for creating a new user.
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'first_name'     => 'required|string|max:255',
            'last_name'      => 'required|string|max:255',
            'email'          => 'nullable|email|max:255|unique:users,email',
            'password'       => 'required|string|min:8',
            'role'           => 'nullable|in:evac_personnel,evac_admin,super_admin',
            'contact_number' => ['nullable', 'string', 'max:25', 'regex:/^[+]?[0-9\s\-()]{10,20}$/', 'unique:users,contact_number'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if (!trim((string) $this->input('email', '')) && !trim((string) $this->input('contact_number', ''))) {
                $v->errors()->add('contact_number', 'Provide at least a contact number or an email address.');
            }
        });
    }
}
