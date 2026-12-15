<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PipelineManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Pipeline $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->sales = Pipeline::where('is_default', true)->firstOrFail();
    }

    /** @param list<string> $permissions */
    private function agent(array $permissions, bool $inSales = true): User
    {
        $role = Role::findOrCreate('rol-'.md5(implode(',', $permissions)).($inSales ? '-ventas' : ''));
        $role->syncPermissions($inSales ? [...$permissions, $this->sales->permission()] : $permissions);

        return User::factory()->create()->assignRole($role);
    }

    private function stage(string $name): PipelineStage
    {
        return $this->sales->stages()->where('name', $name)->firstOrFail();
    }

    public function test_admin_opens_the_default_pipeline_board(): void
    {
        $this->actingAs($this->admin)->get(route('pipelines.index'))
            ->assertRedirect(route('pipelines.show', $this->sales));

        $this->actingAs($this->admin)->get(route('pipelines.show', $this->sales))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pipelines/Board')
                ->has('stages', 5)
                ->where('stages.0.name', 'Nuevo'));
    }

    public function test_agent_cannot_open_a_pipeline_it_is_not_assigned_to(): void
    {
        $agent = $this->agent(['leads.view'], inSales: false);

        $this->actingAs($agent)->get(route('pipelines.show', $this->sales))->assertForbidden();
        $this->actingAs($agent)->get(route('pipelines.index'))
            ->assertInertia(fn (Assert $page) => $page->where('pipeline', null));
    }

    public function test_agents_without_settings_permission_cannot_configure(): void
    {
        $agent = $this->agent(['leads.view', 'leads.edit']);

        $this->actingAs($agent)->get(route('pipelines.edit', $this->sales))->assertForbidden();
        $this->actingAs($agent)->post(route('pipelines.stages.store', $this->sales), [
            'name' => 'X', 'color' => 'info', 'type' => 'open',
        ])->assertForbidden();
    }

    public function test_created_lead_is_assigned_to_its_creator_and_can_be_moved(): void
    {
        $agent = $this->agent(['leads.view', 'leads.create', 'leads.edit']);

        $this->actingAs($agent)->post(route('leads.store'), [
            'name' => 'Ana', 'pipeline_stage_id' => $this->stage('Nuevo')->id, 'assigned_to' => null,
        ])->assertSessionHasNoErrors();

        $lead = Lead::firstOrFail();
        $this->assertSame($agent->id, $lead->assigned_to);

        $this->actingAs($agent)->patch(route('leads.update', $lead), [
            'pipeline_stage_id' => $this->stage('Ganado')->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->stage('Ganado')->id, $lead->fresh()->pipeline_stage_id);
    }

    public function test_lead_cannot_be_moved_without_edit_permission(): void
    {
        $agent = $this->agent(['leads.view']);
        $lead = Lead::create(['pipeline_stage_id' => $this->stage('Nuevo')->id, 'name' => 'Ana', 'assigned_to' => $agent->id]);

        $this->actingAs($agent)->patch(route('leads.update', $lead), [
            'pipeline_stage_id' => $this->stage('Ganado')->id,
        ])->assertForbidden();
    }

    public function test_new_open_stage_goes_before_closed_ones(): void
    {
        $this->actingAs($this->admin)->post(route('pipelines.stages.store', $this->sales), [
            'name' => 'Negociación', 'color' => 'warning', 'type' => 'open',
        ])->assertRedirect(route('pipelines.edit', $this->sales));

        $this->assertSame(
            ['Nuevo', 'Contactado', 'Propuesta', 'Negociación', 'Ganado', 'Perdido'],
            $this->sales->stages()->orderBy('position')->pluck('name')->all(),
        );
    }

    public function test_deleting_a_stage_with_leads_moves_them(): void
    {
        $lead = Lead::create(['pipeline_stage_id' => $this->stage('Contactado')->id, 'name' => 'Ana']);
        $target = $this->stage('Propuesta');

        $this->actingAs($this->admin)->delete(route('pipelines.stages.destroy', [$this->sales, $this->stage('Contactado')]))
            ->assertSessionHasErrors('move_to');

        $this->actingAs($this->admin)->delete(route('pipelines.stages.destroy', [$this->sales, $this->stage('Contactado')]), [
            'move_to' => $target->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($target->id, $lead->fresh()->pipeline_stage_id);
        $this->assertFalse($this->sales->stages()->where('name', 'Contactado')->exists());
    }

    public function test_last_open_stage_cannot_be_deleted_or_closed(): void
    {
        $this->sales->stages()->whereIn('name', ['Contactado', 'Propuesta'])->delete();
        $nuevo = $this->stage('Nuevo');

        $this->actingAs($this->admin)->delete(route('pipelines.stages.destroy', [$this->sales, $nuevo]))
            ->assertSessionHasErrors('stage');
        $this->actingAs($this->admin)->patch(route('pipelines.stages.update', [$this->sales, $nuevo]), [
            'name' => 'Nuevo', 'color' => 'info', 'type' => 'won',
        ])->assertSessionHasErrors('type');
    }

    public function test_settings_assign_channels_and_default(): void
    {
        $support = Pipeline::create(['name' => 'Soporte']);
        $channel = Channel::create(['type' => 'whatsapp', 'external_id' => '123', 'pipeline_id' => $this->sales->id]);

        $this->actingAs($this->admin)->patch(route('pipelines.update', $support), [
            'name' => 'Soporte', 'is_default' => true, 'channels' => [$channel->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame($support->id, $channel->fresh()->pipeline_id);
        $this->assertTrue($support->fresh()->is_default);
        $this->assertFalse($this->sales->fresh()->is_default);

        $this->actingAs($this->admin)->delete(route('pipelines.destroy', $support))->assertSessionHasErrors('pipeline');
        $this->actingAs($this->admin)->delete(route('pipelines.destroy', $this->sales))->assertRedirect(route('pipelines.index'));
    }

    public function test_pipeline_access_is_a_spatie_permission_given_per_role(): void
    {
        $support = Pipeline::create(['name' => 'Soporte']);
        $this->assertTrue(Permission::where('name', $support->permission())->exists());

        $this->actingAs($this->admin)->post(route('roles.store'), [
            'name' => 'soporte',
            'permissions' => ['leads.view_pipeline', $support->permission()],
        ])->assertRedirect(route('roles.index'));

        $agent = User::factory()->create()->assignRole('soporte');
        $this->assertSame([$support->id], Pipeline::visibleTo($agent)->pluck('id')->all());
        $this->actingAs($agent)->get(route('pipelines.show', $this->sales))->assertForbidden();

        $support->delete();
        $this->assertFalse(Permission::where('name', "pipelines.{$support->id}")->exists());
    }
}
