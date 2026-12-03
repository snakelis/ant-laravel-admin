<?php

namespace App\Http\Requests\Api\V1\System;

use App\Models\User;
use App\Services\Auth\LoginSettings;
use App\Services\Auth\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            ...app(LoginSettings::class)->identityRules($this->all(), $user),
            'password' => ['sometimes', 'nullable', 'string', app(PasswordPolicy::class)->rule(), 'max:255'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['integer', Rule::exists('roles', 'id')->where('guard_name', 'web')],
        ];
    }
}
