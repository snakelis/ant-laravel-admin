<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OptionalUsernameLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_options_keep_email_login_and_do_not_expose_configuration(): void
    {
        $this->getJson('/api/v1/auth/options')->assertOk()->assertExactJson([
            'success' => true, 'code' => 'ok', 'message' => 'OK', 'data' => ['username_login' => false],
        ]);
        User::factory()->create(['email' => 'legacy@example.com', 'username' => 'legacy', 'password' => 'old-password']);
        $this->postJson('/api/v1/auth/login', ['login' => 'legacy', 'password' => 'old-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->assertGuest('web');
        $this->postJson('/api/v1/auth/login', ['login' => 'legacy@example.com', 'password' => 'old-password'])
            ->assertOk()->assertJsonPath('data.user.email', 'legacy@example.com');
    }

    public function test_enabled_username_login_uses_session_auth_and_preserves_permission_boundaries(): void
    {
        config(['foundation.username_login' => true]);
        $user = User::factory()->create(['username' => 'operator', 'email' => null, 'password' => 'old-password']);
        $this->getJson('/api/v1/auth/options')->assertOk()->assertJsonPath('data.username_login', true);
        $this->postJson('/api/v1/auth/login', ['login' => 'operator', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->assertGuest('web');
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['login' => 'operator', 'password' => 'old-password', 'remember' => true])
            ->assertOk()->assertJsonPath('data.user.username', 'operator')->assertJsonPath('data.user.email', null);
        $this->assertAuthenticatedAs($user, 'web');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.user.username', 'operator');
        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertGuest('web');
        // 测试进程复用应用容器，清除上一请求中 Sanctum RequestGuard 缓存的用户。
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_enabled_option_keeps_legacy_email_requests_and_rejects_ambiguous_input(): void
    {
        config(['foundation.username_login' => true]);
        User::factory()->create(['email' => 'legacy@example.com', 'password' => 'old-password']);
        $this->postJson('/api/v1/auth/login', ['login' => 'operator', 'email' => 'legacy@example.com', 'password' => 'old-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/auth/login', ['login' => ['operator'], 'password' => 'old-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->postJson('/api/v1/auth/login', ['email' => 'legacy@example.com', 'password' => 'old-password'])
            ->assertOk()->assertJsonPath('data.user.username', null);
    }

    public function test_usernames_and_email_aliases_share_the_same_login_rate_limit(): void
    {
        config(['foundation.username_login' => true]);
        User::factory()->create(['username' => 'limited', 'email' => 'limited@example.com', 'password' => 'correct-password']);
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($i + 1)])
                ->postJson('/api/v1/auth/login', ['login' => $i % 2 ? 'LIMITED' : 'limited@example.com', 'password' => 'wrong'])
                ->assertUnprocessable();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.100'])
            ->postJson('/api/v1/auth/login', ['email' => 'LIMITED@example.com', 'password' => 'correct-password'])
            ->assertStatus(429)->assertHeader('Retry-After');
        $this->assertGuest('web');
    }

    public function test_account_only_users_can_be_created_and_updated_without_losing_the_last_identifier(): void
    {
        config(['foundation.username_login' => true]);
        $actor = User::factory()->create();
        foreach (['view', 'create', 'update'] as $action) {
            $actor->givePermissionTo(Permission::findOrCreate('system.user.'.$action, 'web'));
        }
        Sanctum::actingAs($actor);
        $payload = ['name' => 'Operator', 'username' => 'operator', 'password' => 'Test-only-Secure42!'];
        $id = $this->postJson('/api/v1/users', $payload)->assertCreated()
            ->assertJsonPath('data.username', 'operator')->assertJsonPath('data.email', null)->json('data.id');
        $hash = User::findOrFail($id)->password;
        $this->patchJson('/api/v1/users/'.$id, ['name' => 'Renamed'])->assertOk();
        $this->assertSame($hash, User::findOrFail($id)->password);
        $this->getJson('/api/v1/users?search=operator')->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson('/api/v1/users/'.$id, ['username' => null])->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$id, ['email' => 'operator@example.com', 'username' => null])->assertOk();
        $this->patchJson('/api/v1/users/'.$id, ['email' => null])->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$id, ['email' => null, 'username' => 'operator'])->assertOk();

        // 多个无邮箱用户依靠不同账号区分，MySQL 唯一索引允许多个 NULL 邮箱。
        $this->postJson('/api/v1/users', [...$payload, 'username' => 'another'])->assertCreated();
        $this->postJson('/api/v1/users', [...$payload, 'username' => 'OPERATOR'])->assertUnprocessable()->assertJsonValidationErrors('username');
        foreach (['ab', 'has space', 'name@example.com', '-invalid'] as $username) {
            $this->postJson('/api/v1/users', [...$payload, 'username' => $username])->assertUnprocessable()->assertJsonValidationErrors('username');
        }
        $this->postJson('/api/v1/users', [...$payload, 'username' => null])->assertUnprocessable();
    }

    public function test_disabled_option_requires_email_and_prohibits_setting_usernames(): void
    {
        $actor = User::factory()->create();
        $actor->givePermissionTo(Permission::findOrCreate('system.user.create', 'web'));
        $actor->givePermissionTo(Permission::findOrCreate('system.user.update', 'web'));
        Sanctum::actingAs($actor);
        $payload = ['name' => 'Operator', 'username' => 'operator', 'password' => 'Test-only-Secure42!'];
        $this->postJson('/api/v1/users', $payload)->assertUnprocessable()->assertJsonValidationErrors(['email', 'username']);
        $this->patchJson('/api/v1/users/'.$actor->id, ['email' => null])->assertUnprocessable()->assertJsonValidationErrors('email');
    }
}
