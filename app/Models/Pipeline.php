<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Permission;

/**
 * @property int $id
 * @property string $name
 * @property bool $is_default
 * @property int $position
 */
class Pipeline extends Model
{
    protected $guarded = [];

    // Cada pipeline tiene su permiso de Spatie; se asigna a roles en "Roles y Permisos".
    protected static function booted(): void
    {
        static::created(fn (Pipeline $p) => Permission::findOrCreate($p->permission()));
        static::deleted(fn (Pipeline $p) => Permission::where('name', $p->permission())->delete());
    }

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** "pipelines.{id}": quien lo tiene ve este pipeline. */
    public function permission(): string
    {
        return "pipelines.{$this->id}";
    }

    public function stages(): HasMany
    {
        return $this->hasMany(PipelineStage::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    /** Con "leads.view_all" todos; si no, los que su rol (o él directamente) tiene permitidos. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->can('leads.view_all')) {
            return;
        }

        $ids = $user->getAllPermissions()->pluck('name')
            ->filter(fn (string $name) => str_starts_with($name, 'pipelines.'))
            ->map(fn (string $name) => (int) substr($name, strlen('pipelines.')));

        $query->whereIn('id', $ids->all());
    }

    /** Primera columna abierta: donde entran los leads nuevos. */
    public function entryStage(): ?PipelineStage
    {
        return $this->stages()->where('type', 'open')->orderBy('position')->first();
    }
}
