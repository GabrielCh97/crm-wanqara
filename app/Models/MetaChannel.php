<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $type whatsapp | messenger | instagram
 * @property string $external_id phone_number_id | page_id | instagram account id
 * @property string|null $name
 * @property string|null $display_name
 * @property string|null $phone_number
 * @property string|null $waba_id
 * @property string|null $facebook_page_id
 * @property string|null $access_token
 * @property bool $webhook_verified
 */
class MetaChannel extends Model
{
    protected $guarded = [];

    /** Never serialize the token to the browser. */
    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'webhook_verified' => 'boolean',
            'access_token' => 'encrypted',
        ];
    }
}
