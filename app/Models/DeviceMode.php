<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One library mode of a device + its curation (see the migration). */
class DeviceMode extends Model
{
    protected $fillable = ['device_id', 'segment', 'slot', 'name', 'audio', 'enabled', 'label'];

    protected function casts(): array
    {
        return [
            'slot' => 'integer',
            'audio' => 'boolean',
            'enabled' => 'boolean',
        ];
    }
}
