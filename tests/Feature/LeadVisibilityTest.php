<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Pipeline $mine;

    private User $other;

    private Lead $myLead;

    private Lead $othersLead;

    private Lead $foreignLead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->other = User::factory()->create();
        $this->mine = Pipeline::where('is_default', true)->firstOrFail();
        $foreign = Pipeline::create(['name' => 'Soporte']);
        $foreignStage = $foreign->stages()->create(['name' => 'Nuevo']);
        $stage = $this->mine->stages()->first();

        $this->myLead = Lead::create(['pipeline_stage_id' => $stage->id, 'name' => 'Mío']);
        $this->othersLead = Lead::create(['pipeline_stage_id' => $stage->id, 'name' => 'De otro', 'assigned_to' => $this->other->id]);
        $this->foreignLead = Lead::create(['pipeline_stage_id' => $foreignStage->id, 'name' => 'Otro pipeline']);
    }

    /** @param list<string> $permissions */
    private function agent(array $permissions): User
    {
        $role = Role::findOrCreate('rol-'.md5(implode(',', $permissions)));
        // El rol ve el pipeline "mine" por su permiso de Spatie.
        $role->syncPermissions([...$permissions, $this->mine->permission()]);
        $user = User::factory()->create()->assignRole($role);
        $this->myLead->update(['assigned_to' => $user->id]);

        return $user;
    }

    /** @return list<string> */
    private function visibleNames(User $user): array
    {
        return Lead::visibleTo($user)->orderBy('id')->pluck('name')->all();
    }

    public function test_without_view_permission_sees_nothing(): void
    {
        $this->assertSame([], $this->visibleNames($this->agent([])));
    }

    public function test_base_view_sees_only_own_leads_in_assigned_pipelines(): void
    {
        $this->assertSame(['Mío'], $this->visibleNames($this->agent(['leads.view'])));
    }

    public function test_pipeline_scope_sees_every_lead_of_assigned_pipelines(): void
    {
        $user = $this->agent(['leads.view', 'leads.view_pipeline']);

        $this->assertSame(['Mío', 'De otro'], $this->visibleNames($user));
    }

    public function test_all_scope_and_admin_see_everything(): void
    {
        $all = ['Mío', 'De otro', 'Otro pipeline'];

        $this->assertSame($all, $this->visibleNames($this->agent(['leads.view', 'leads.view_all'])));
        $this->assertSame($all, $this->visibleNames(User::factory()->create()->assignRole('admin')));
    }

    public function test_can_edit_and_delete_others_leads_it_sees_when_permitted(): void
    {
        $user = $this->agent(['leads.view', 'leads.view_pipeline', 'leads.edit', 'leads.delete']);

        $this->assertTrue($user->can('update', $this->othersLead));
        $this->assertTrue($user->can('delete', $this->othersLead));
        $this->assertFalse($user->can('update', $this->foreignLead));
    }

    public function test_seeing_a_lead_without_edit_permission_does_not_allow_editing(): void
    {
        $user = $this->agent(['leads.view', 'leads.view_pipeline']);

        $this->assertTrue($user->can('view', $this->othersLead));
        $this->assertFalse($user->can('update', $this->othersLead));
        $this->assertFalse($user->can('delete', $this->othersLead));
    }

    public function test_roles_screen_validates_and_saves_lead_scope(): void
    {
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)->post(route('roles.store'), [
            'name' => 'supervisor',
            'permissions' => ['leads.view_pipeline'],
        ])->assertRedirect(route('roles.index'));

        $role = Role::findByName('supervisor');
        $this->assertTrue($role->hasPermissionTo('leads.view_pipeline'));
        $this->assertTrue($role->hasPermissionTo('leads.view'));
    }
}
