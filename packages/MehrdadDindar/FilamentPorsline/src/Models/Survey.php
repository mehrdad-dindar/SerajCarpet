<?php

namespace MehrdadDindar\FilamentPorsline\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Survey extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'active'      => 'boolean',
        'is_stopped'  => 'boolean',
        'is_template' => 'boolean',
        'settings'    => 'array',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeNotStopped(Builder $query): Builder
    {
        return $query->where('is_stopped', false);
    }

    public function getPublicUrlAttribute(): string
    {
        $slug = $this->url_slug ?: $this->preview_code;
        return "https://survey.porsline.ir/s/{$slug}";
    }
}
