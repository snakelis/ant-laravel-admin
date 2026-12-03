<?php

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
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
        $usesLogin = $this->exists('login');
        $usernameEnabled = (bool) config('foundation.username_login', false);

        return [
            'login' => [$usesLogin ? 'required' : 'sometimes', 'string', ...($usernameEnabled ? [] : ['email:rfc']), 'max:255'],
            'email' => [$usesLogin ? 'prohibited' : 'required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'max:4096'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $key = $this->exists('login') ? 'login' : 'email';
        $login = $this->string($key)->toString();
        $column = config('foundation.username_login', false) && ! str_contains($login, '@') ? 'username' : 'email';

        if (Auth::guard('web')->attempt([$column => $login, 'password' => $this->input('password')], $this->boolean('remember'))) {
            return;
        }

        throw ValidationException::withMessages([
            $key => __('auth.failed'),
        ]);
    }
}
