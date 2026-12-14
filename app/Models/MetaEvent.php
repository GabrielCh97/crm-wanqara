<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetaEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
