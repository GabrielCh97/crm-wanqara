<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChannelEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
