<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

        RateLimiter::for('login', function (Request $request): array {
            $login = $request->input('login', $request->input('email'));
            $account = is_string($login) ? mb_strtolower(trim($login)) : '';
            $userId = config('foundation.username_login', false) && $account !== '' && mb_strlen($account) <= 255
                ? User::query()->where(str_contains($account, '@') ? 'email' : 'username', $account)->value('id')
                : null;
            $limitKey = $userId ? 'user:'.$userId : 'login:'.$account;

            return [
                Limit::perMinute(5)->by('account:'.hash('sha256', $limitKey)),
                Limit::perMinute(30)->by('ip:'.hash('sha256', (string) $request->ip())),
            ];
        });
    }
}
