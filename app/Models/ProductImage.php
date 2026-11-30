<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductImage extends Model
{
    protected $guarded = [];

    /** Mirrors the column defaults so a freshly created model is usable without a reload. */
    protected $attributes = ['position' => 0, 'is_primary' => false];

    protected function casts(): array
    {
        return [
            'derivatives' => 'array',
            'is_primary' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }


    public function url(string $size = 'md'): string
    {
        $path = $this->derivatives[$size] ?? $this->path;

        return \Illuminate\Support\Facades\Storage::disk(config('sendian.uploads.catalog_disk'))->url($path);
    }

    public function srcset(): string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk(config('sendian.uploads.catalog_disk'));
        $widths = ['sm' => 160, 'md' => 480, 'lg' => 960];
        $parts = [];
        foreach ($widths as $key => $w) {
            if (isset($this->derivatives[$key])) {
                $parts[] = $disk->url($this->derivatives[$key]).' '.$w.'w';
            }
        }

        return implode(', ', $parts);
    }
}
