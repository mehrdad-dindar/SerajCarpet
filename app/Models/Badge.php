<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Badge extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'color',
        'icon',
        'description',
        'is_visible_to_driver',
    ];

    protected $casts = [
        'is_visible_to_driver' => 'boolean',
    ];

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'badge_customer')->withTimestamps();
    }

    public function scopeVisibleToDriver(Builder $query): Builder
    {
        return $query->where('is_visible_to_driver', true);
    }
}
