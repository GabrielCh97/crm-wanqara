<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    public function test_agents_cannot_manage_users(): void
    {
        $agent = User::factory()->create()->assignRole('agente');

        $this->actingAs($agent)->get(route('users.index'))->assertForbidden();
        $this->actingAs($agent)->delete(route('users.destroy', $this->admin))->assertForbidden();
        $this->assertModelExists($this->admin);
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'role' => 'agente',
        ])->assertSessionHasErrors(['password' => 'El campo contraseña es obligatorio.']);
    }

    public function test_admin_sees_users_and_their_permissions(): void
    {
        $this->actingAs($this->admin)->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/Index')
                ->where('users.0.role', 'admin')
                ->where('auth.can', fn ($can) => count($can) === count(RolesAndPermissionsSeeder::permissions())
                    && collect($can)->every(fn ($allowed) => $allowed === true)));
    }

    public function test_admin_creates_a_verified_user_with_a_role(): void
    {
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'secret-password',
            'role' => 'agente',
        ])->assertRedirect(route('users.index'));

        $ana = User::whereEmail('ana@example.com')->firstOrFail();
        $this->assertTrue($ana->hasRole('agente'));
        $this->assertNotNull($ana->email_verified_at);
        $this->assertFalse($ana->can('users.view'));
    }

    public function test_viewing_users_does_not_allow_creating_or_deleting_them(): void
    {
        $viewer = User::factory()->create()->assignRole(Role::create(['name' => 'rrhh'])->givePermissionTo('users.view'));

        $this->actingAs($viewer)->get(route('users.index'))->assertOk();
        $this->actingAs($viewer)->post(route('users.store'), [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-password', 'role' => 'agente',
        ])->assertForbidden();
        $this->actingAs($viewer)->delete(route('users.destroy', $this->admin))->assertForbidden();
    }

    public function test_blank_password_on_update_keeps_the_old_one(): void
    {
        $user = User::factory()->create()->assignRole('agente');
        $hash = $user->password;

        $this->actingAs($this->admin)->patch(route('users.update', $user), [
            'name' => 'Nuevo', 'email' => $user->email, 'role' => 'admin', 'password' => '',
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        $this->assertSame($hash, $user->password);
        $this->assertTrue($user->hasRole('admin'));
    }

    public function test_admin_cannot_demote_or_delete_themselves(): void
    {
        $this->actingAs($this->admin)->patch(route('users.update', $this->admin), [
            'name' => 'Yo', 'email' => $this->admin->email, 'role' => 'agente',
        ])->assertSessionHasErrors('role');

        $this->actingAs($this->admin)->delete(route('users.destroy', $this->admin))->assertStatus(422);

        $this->assertTrue($this->admin->fresh()->hasRole('admin'));
    }

    public function test_seeder_promotes_the_oldest_user_when_no_admin_exists(): void
    {
        $this->admin->syncRoles([]);

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(User::orderBy('id')->first()->hasRole('admin'));
    }
}
