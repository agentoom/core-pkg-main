<?php

namespace Agentoom\Core\Tests\Feature\Admin;

use Agentoom\Core\Livewire\Admin\UserCreateEdit;
use Agentoom\Core\Models\User as CoreUser;
use Agentoom\Core\Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

class UserCreateEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'superadmin', 'guard_name' => 'web']);
        Role::create(['name' => 'admin', 'guard_name' => 'web']);
    }

    public function test_editing_user_syncs_roles_on_configured_user_model_not_core_user(): void
    {
        $superadmin = User::factory()->create();
        $superadmin->assignRole('superadmin');

        $targetUser = User::factory()->create();
        $adminRole = Role::findByName('admin', 'web');

        $this->actingAs($superadmin)
            ->get(route('admin.users.edit', $targetUser))
            ->assertOk();

        Livewire::actingAs($superadmin)
            ->test(UserCreateEdit::class, ['user' => (string) $targetUser->id])
            ->set('role', 'admin')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $adminRole->id,
            'model_type' => User::class,
            'model_id' => $targetUser->id,
        ]);

        $this->assertDatabaseMissing('model_has_roles', [
            'model_type' => CoreUser::class,
            'model_id' => $targetUser->id,
        ]);
    }

    public function test_creating_user_syncs_roles_on_configured_user_model(): void
    {
        $superadmin = User::factory()->create();
        $superadmin->assignRole('superadmin');

        $adminRole = Role::findByName('admin', 'web');

        Livewire::actingAs($superadmin)
            ->test(UserCreateEdit::class)
            ->set('name', 'New Admin')
            ->set('email', 'new-admin@example.com')
            ->set('password', 'password123')
            ->set('password_confirmation', 'password123')
            ->set('role', 'admin')
            ->call('save')
            ->assertHasNoErrors();

        $createdUser = User::where('email', 'new-admin@example.com')->firstOrFail();

        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $adminRole->id,
            'model_type' => User::class,
            'model_id' => $createdUser->id,
        ]);

        $this->assertDatabaseMissing('model_has_roles', [
            'model_type' => CoreUser::class,
            'model_id' => $createdUser->id,
        ]);
    }
}
