<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $pipeline_stage_id
 * @property int|null $channel_id
 * @property string|null $sender_id
 * @property string|null $name
 * @property string|null $phone
 * @property int|null $assigned_to
 * @property int $position
 */
class Lead extends Model
{
    protected $guarded = [];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'pipeline_stage_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Leads que el usuario puede ver: todos, los de sus pipelines o solo los suyos, según su permiso más amplio. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can('leads.view_all')) {
            return;
        }

        if (! $user->can('leads.view')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('stage', fn (Builder $q) => $q->whereIn('pipeline_id', Pipeline::visibleTo($user)->select('id')));

        if (! $user->can('leads.view_pipeline')) {
            $query->where('assigned_to', $user->id);
        }
    }
}
