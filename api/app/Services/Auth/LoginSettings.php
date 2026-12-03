<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Validation\Rule;

class LoginSettings
{
    public function settings(): array
    {
        return ['username_login' => (bool) config('foundation.username_login', false)];
    }

    /** @return array<string, array> */
    public function identityRules(array $input, ?User $user = null): array
    {
        $enabled = $this->settings()['username_login'];
        $email = array_key_exists('email', $input) ? $input['email'] : $user?->email;
        $username = array_key_exists('username', $input) ? $input['username'] : $user?->username;

        return [
            'email' => [Rule::requiredIf(blank($email) && (! $enabled || blank($username))), 'nullable', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'username' => [Rule::prohibitedIf(! $enabled), Rule::requiredIf($enabled && blank($email) && blank($username)), 'nullable', 'string', 'regex:/\A[a-zA-Z0-9][a-zA-Z0-9_.-]{2,63}\z/', Rule::unique('users', 'username')->ignore($user?->id)],
        ];
    }
}
