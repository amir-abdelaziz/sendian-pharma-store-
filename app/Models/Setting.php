<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';
}
