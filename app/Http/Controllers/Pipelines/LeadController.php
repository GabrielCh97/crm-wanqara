<?php

namespace App\Http\Controllers\Pipelines;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class LeadController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['pipeline_stage_id' => ['required', 'integer', Rule::exists('pipeline_stages', 'id')]]);
        $stage = PipelineStage::findOrFail($request->integer('pipeline_stage_id'));
        abort_unless(Pipeline::visibleTo($request->user())->whereKey($stage->pipeline_id)->exists(), 403);

        $data = $request->validate($this->rules($stage->pipeline, $request));

        // Sin responsable elegido, queda para quien lo crea: así no lo pierde de vista.
        $data['assigned_to'] ??= $request->user()->id;

        Lead::create($data + [
            'pipeline_stage_id' => $stage->id,
            'position' => (int) $stage->leads()->max('position') + 1,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead creado.']);

        return back();
    }

    /** Edita los datos o lo mueve de columna (al arrastrar llega solo pipeline_stage_id). */
    public function update(Request $request, Lead $lead): RedirectResponse
    {
        Gate::authorize('update', $lead);
        $pipeline = $lead->stage->pipeline;

        $data = $request->validate([
            'pipeline_stage_id' => ['sometimes', 'integer', Rule::exists('pipeline_stages', 'id')->where('pipeline_id', $pipeline->id)],
        ] + array_map(fn (array $r) => ['sometimes', ...$r], $this->rules($pipeline, $request, $lead->assigned_to)));

        if (isset($data['pipeline_stage_id']) && $data['pipeline_stage_id'] !== $lead->pipeline_stage_id) {
            $data['position'] = (int) Lead::where('pipeline_stage_id', $data['pipeline_stage_id'])->max('position') + 1;
        }

        $lead->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead actualizado.']);

        return back();
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        Gate::authorize('delete', $lead);

        $lead->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead eliminado.']);

        return back();
    }

    /** @return array<string, list<mixed>> */
    private function rules(Pipeline $pipeline, Request $request, ?int $current = null): array
    {
        // El responsable actual sigue siendo válido aunque ya no sea agente del pipeline.
        $allowed = [...array_column(PipelineController::assignees($pipeline, $request->user()), 'id'), $current];

        return [
            'name' => ['required_without:phone', 'nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'assigned_to' => ['nullable', 'integer', Rule::in(array_filter($allowed))],
        ];
    }
}
