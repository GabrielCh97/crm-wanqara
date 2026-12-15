<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $type whatsapp | messenger | instagram | tiktok
 * @property string $external_id
 * @property string|null $name
 * @property string|null $display_name
 * @property string|null $phone_number
 * @property string|null $waba_id
 * @property string|null $facebook_page_id
 * @property string|null $access_token
 * @property bool $webhook_verified
 * @property int|null $pipeline_id
 */
class Channel extends Model
{
    protected $guarded = [];

    protected $hidden = ['access_token'];

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    protected function casts(): array
    {
        return [
            'webhook_verified' => 'boolean',
            'access_token' => 'encrypted',
        ];
    }
}
