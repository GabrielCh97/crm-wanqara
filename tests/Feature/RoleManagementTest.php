<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    public function test_agents_cannot_manage_roles(): void
    {
        $agent = User::factory()->create()->assignRole('agente');

        $this->actingAs($agent)->get(route('roles.index'))->assertForbidden();
        $this->actingAs($agent)->post(route('roles.store'), ['name' => 'x'])->assertForbidden();
    }

    public function test_admin_lists_roles_with_permissions_and_user_counts(): void
    {
        $this->actingAs($this->admin)->get(route('roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('roles/Index')
                ->where('roles.0.name', 'admin')
                ->where('roles.0.users_count', 1)
                ->where('modules', RolesAndPermissionsSeeder::MODULES)
                ->where('actions', RolesAndPermissionsSeeder::ACTIONS));
    }

    public function test_created_role_grants_its_permissions_to_its_users(): void
    {
        $this->actingAs($this->admin)->post(route('roles.store'), [
            'name' => 'supervisor',
            // "view" is not sent: creating implies it.
            'permissions' => ['whatsapp.create'],
        ])->assertRedirect(route('roles.index'));

        $user = User::factory()->create()->assignRole('supervisor');

        $this->assertTrue($user->can('whatsapp.create'));
        $this->assertTrue($user->can('whatsapp.view'));
        $this->assertFalse($user->can('whatsapp.delete'));
        $this->assertFalse($user->can('instagram.view'));
        $this->actingAs($user)->get(route('integrations.show', 'whatsapp'))->assertOk();
    }

    public function test_unknown_permissions_and_duplicate_names_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('roles.store'), ['name' => 'agente', 'permissions' => ['everything']])
            ->assertSessionHasErrors(['name', 'permissions.0']);
    }

    public function test_admin_role_cannot_be_changed_or_deleted(): void
    {
        $admin = Role::findByName('admin');

        $this->actingAs($this->admin)->patch(route('roles.update', $admin), ['name' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->delete(route('roles.destroy', $admin))->assertForbidden();
        $this->actingAs($this->admin)->post(route('roles.store'), ['name' => 'admin'])->assertSessionHasErrors('name');
    }

    public function test_role_in_use_is_not_deleted_but_an_empty_one_is(): void
    {
        $agente = Role::findByName('agente');
        User::factory()->create()->assignRole('agente');

        $this->actingAs($this->admin)->delete(route('roles.destroy', $agente))->assertSessionHasErrors('role');
        $this->assertModelExists($agente);

        $empty = Role::create(['name' => 'temporal']);
        $this->actingAs($this->admin)->delete(route('roles.destroy', $empty))->assertRedirect(route('roles.index'));
        $this->assertModelMissing($empty);
    }

    public function test_reseeding_keeps_permissions_edited_in_the_ui(): void
    {
        Role::findByName('agente')->givePermissionTo('whatsapp.edit');

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::findByName('agente')->hasPermissionTo('whatsapp.edit'));
    }

    public function test_old_manage_permissions_become_every_action_on_their_modules(): void
    {
        $old = Permission::create(['name' => 'integrations.manage']);
        Role::findByName('agente')->givePermissionTo($old);

        $this->seed(RolesAndPermissionsSeeder::class);

        $agente = Role::findByName('agente')->fresh();
        $this->assertTrue($agente->hasPermissionTo('instagram.delete'));
        $this->assertFalse($agente->hasPermissionTo('users.view'));
        $this->assertModelMissing($old);
    }
}
