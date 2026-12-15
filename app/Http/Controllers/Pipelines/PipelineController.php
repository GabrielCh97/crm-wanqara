<?php

namespace App\Http\Controllers\Pipelines;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PipelineController extends Controller
{
    public const COLORS = ['neutral', 'primary', 'info', 'success', 'warning', 'error'];

    public const STAGE_TYPES = ['open', 'won', 'lost'];

    public function index(Request $request): Response|RedirectResponse
    {
        $first = Pipeline::visibleTo($request->user())->orderBy('position')->orderBy('id')->first();

        return $first
            ? to_route('pipelines.show', $first)
            : Inertia::render('pipelines/Board', ['pipelines' => [], 'pipeline' => null, 'stages' => [], 'assignees' => []]);
    }

    public function show(Request $request, Pipeline $pipeline): Response
    {
        $user = $request->user();
        abort_unless(Pipeline::visibleTo($user)->whereKey($pipeline->id)->exists(), 403);

        // shortcut: carga todos los leads visibles; paginar por columna si pasan de ~500 por pipeline.
        $stages = $pipeline->stages()->orderBy('position')
            ->with(['leads' => fn ($q) => $q->visibleTo($user)->orderBy('position')->with(['assignee:id,name', 'channel:id,type,name'])])
            ->get();

        return Inertia::render('pipelines/Board', [
            'pipelines' => Pipeline::visibleTo($user)->orderBy('position')->orderBy('id')->get(['id', 'name']),
            'pipeline' => $pipeline->only('id', 'name'),
            'stages' => $stages->map(fn (PipelineStage $s) => [
                ...$s->only('id', 'name', 'color', 'type'),
                'leads' => $s->leads->map(fn (Lead $l) => [
                    ...$l->only('id', 'name', 'phone', 'pipeline_stage_id', 'assigned_to'),
                    'assignee' => $l->assignee?->name,
                    'channel' => $l->channel?->type,
                ]),
            ]),
            'assignees' => self::assignees($pipeline, $user),
        ]);
    }

    public function edit(Pipeline $pipeline): Response
    {
        return Inertia::render('pipelines/Settings', [
            'pipeline' => $pipeline->only('id', 'name', 'is_default'),
            'stages' => $pipeline->stages()->orderBy('position')->withCount('leads')->get(['id', 'pipeline_id', 'name', 'color', 'type']),
            'channels' => Channel::with('pipeline:id,name')->orderBy('type')->orderBy('name')->get()
                ->map(fn (Channel $c) => [
                    'id' => $c->id,
                    'type' => $c->type,
                    'name' => $c->display_name ?: $c->name ?: $c->external_id,
                    'pipeline_id' => $c->pipeline_id,
                    'pipeline' => $c->pipeline?->name,
                ]),
            'colors' => self::COLORS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $pipeline = DB::transaction(function () use ($data) {
            $pipeline = Pipeline::create($data + ['position' => (int) Pipeline::max('position') + 1]);
            $pipeline->stages()->createMany([
                ['name' => 'Nuevo', 'color' => 'info', 'type' => 'open', 'position' => 0],
                ['name' => 'Ganado', 'color' => 'success', 'type' => 'won', 'position' => 1],
                ['name' => 'Perdido', 'color' => 'error', 'type' => 'lost', 'position' => 2],
            ]);

            return $pipeline;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pipeline creado.']);

        return to_route('pipelines.edit', $pipeline);
    }

    public function update(Request $request, Pipeline $pipeline): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_default' => ['boolean'],
            'channels' => ['array'],
            'channels.*' => ['integer', Rule::exists('channels', 'id')],
        ]);

        DB::transaction(function () use ($pipeline, $data) {
            $pipeline->update(['name' => $data['name']]);

            // Siempre hay un pipeline por defecto: solo se cambia marcando otro.
            if (! empty($data['is_default']) && ! $pipeline->is_default) {
                Pipeline::where('is_default', true)->update(['is_default' => false]);
                $pipeline->update(['is_default' => true]);
            }

            $channels = $data['channels'] ?? [];
            Channel::where('pipeline_id', $pipeline->id)->whereNotIn('id', $channels)->update(['pipeline_id' => null]);
            Channel::whereIn('id', $channels)->update(['pipeline_id' => $pipeline->id]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pipeline actualizado.']);

        return to_route('pipelines.edit', $pipeline);
    }

    public function destroy(Pipeline $pipeline): RedirectResponse
    {
        if ($pipeline->is_default) {
            return back()->withErrors(['pipeline' => 'Marca otro pipeline como predeterminado antes de eliminar este.']);
        }

        if (Lead::whereIn('pipeline_stage_id', $pipeline->stages()->select('id'))->exists()) {
            return back()->withErrors(['pipeline' => 'Este pipeline tiene leads. Muévelos o elimínalos antes.']);
        }

        $pipeline->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pipeline eliminado.']);

        return to_route('pipelines.index');
    }

    /**
     * A quién se puede asignar un lead: quien ve el pipeline (por rol o directo), los admins y quien asigna.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function assignees(Pipeline $pipeline, User $user): array
    {
        return User::permission([$pipeline->permission(), 'leads.view_all'])->get(['users.id', 'users.name'])
            ->merge(User::role('admin')->get(['users.id', 'users.name']))
            ->push($user)->unique('id')->sortBy('name')
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all();
    }
}
