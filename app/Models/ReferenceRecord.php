<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Shared shape of the reusable catalog reference tables
 * (manufacturers, agents, categories).
 *
 * @property int $id
 * @property string $name
 * @property string $name_normalized
 * @property bool $is_active
 */
abstract class ReferenceRecord extends Model
{
    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
