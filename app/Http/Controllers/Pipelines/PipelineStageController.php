<?php

namespace App\Http\Controllers\Pipelines;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

// Columnas del pipeline. Todo cambio de estructura exige "pipeline_settings.edit".
class PipelineStageController extends Controller
{
    public function store(Request $request, Pipeline $pipeline): RedirectResponse
    {
        $data = $request->validate($this->rules());

        // Una columna abierta nueva va antes de ganado/perdido; las cerradas, al final.
        $closed = $pipeline->stages()->where('type', '!=', 'open')->min('position');

        DB::transaction(function () use ($pipeline, $data, $closed) {
            if ($data['type'] === 'open' && $closed !== null) {
                $pipeline->stages()->where('position', '>=', $closed)->increment('position');
                $position = $closed;
            } else {
                $position = (int) $pipeline->stages()->max('position') + 1;
            }

            $pipeline->stages()->create($data + ['position' => $position]);
        });

        return $this->done($pipeline, 'Columna creada.');
    }

    public function update(Request $request, Pipeline $pipeline, PipelineStage $stage): RedirectResponse
    {
        $data = $request->validate($this->rules());

        if ($stage->type === 'open' && $data['type'] !== 'open' && $this->isLastOpen($pipeline, $stage)) {
            return back()->withErrors(['type' => 'El pipeline necesita al menos una columna abierta para recibir leads.']);
        }

        $stage->update($data);

        return $this->done($pipeline, 'Columna actualizada.');
    }

    public function reorder(Request $request, Pipeline $pipeline): RedirectResponse
    {
        $ids = $pipeline->stages()->pluck('id')->all();
        $data = $request->validate([
            'stages' => ['required', 'array', 'size:'.count($ids)],
            'stages.*' => ['integer', 'distinct', Rule::in($ids)],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['stages'] as $position => $id) {
                PipelineStage::whereKey($id)->update(['position' => $position]);
            }
        });

        return $this->done($pipeline, 'Orden guardado.');
    }

    public function destroy(Request $request, Pipeline $pipeline, PipelineStage $stage): RedirectResponse
    {
        if ($stage->type === 'open' && $this->isLastOpen($pipeline, $stage)) {
            return back()->withErrors(['stage' => 'No puedes eliminar la única columna abierta del pipeline.']);
        }

        $hasLeads = $stage->leads()->exists();
        $data = $request->validate([
            'move_to' => [
                Rule::requiredIf($hasLeads), 'nullable', 'integer', 'not_in:'.$stage->id,
                Rule::exists('pipeline_stages', 'id')->where('pipeline_id', $pipeline->id),
            ],
        ], ['move_to.required' => 'Elige a qué columna mover sus leads.']);

        DB::transaction(function () use ($stage, $data, $hasLeads) {
            if ($hasLeads) {
                $stage->leads()->update(['pipeline_stage_id' => $data['move_to']]);
            }
            $stage->delete();
        });

        return $this->done($pipeline, 'Columna eliminada.');
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'color' => ['required', Rule::in(PipelineController::COLORS)],
            'type' => ['required', Rule::in(PipelineController::STAGE_TYPES)],
        ];
    }

    private function isLastOpen(Pipeline $pipeline, PipelineStage $stage): bool
    {
        return ! $pipeline->stages()->where('type', 'open')->whereKeyNot($stage->id)->exists();
    }

    private function done(Pipeline $pipeline, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('pipelines.edit', $pipeline);
    }
}
