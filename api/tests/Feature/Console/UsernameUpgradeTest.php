<?php

namespace Tests\Feature\Console;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UsernameUpgradeTest extends TestCase
{
    use DatabaseMigrations;

    public function test_incremental_migration_preserves_existing_users_passwords_and_permissions(): void
    {
        $migration = require database_path('migrations/2026_12_03_000000_add_username_to_users_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'username'));
        $user = User::factory()->create(['email' => 'legacy@example.com', 'password' => 'old-password']);
        $user->givePermissionTo(Permission::findOrCreate('system.user.view', 'web'));
        $user->assignRole(Role::findOrCreate('operator', 'web'));
        $hash = $user->password;

        $migration->up();

        $this->assertSame($hash, $user->refresh()->password);
        $this->assertNull($user->username);
        $this->assertTrue($user->can('system.user.view'));
        $this->assertTrue($user->hasRole('operator'));
        $this->postJson('/api/v1/auth/login', ['email' => 'legacy@example.com', 'password' => 'old-password'])
            ->assertOk()->assertJsonPath('data.user.id', $user->id);
        $user->update(['username' => 'legacy']);
        try {
            $migration->down();
            $this->fail('必须阻止丢失已有账号字段的回滚。');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('回滚前', $exception->getMessage());
        } finally {
            $user->update(['username' => null]);
        }
        $this->assertTrue(Schema::hasColumn('users', 'username'));
    }
}
