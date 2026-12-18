<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Permission;

class Menu extends Model
{
    protected $fillable = [
        'name',
        'icon',
        'order',
        'route',
        'permission_id',
        'is_submenu',
    ];

    protected $casts = [
        'is_submenu' => 'boolean',
    ];

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(Link::class)
            ->orderBy('order');
    }
}
