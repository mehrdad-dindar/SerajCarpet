<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Comment extends Model implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'is_visible_to_driver' => 'boolean',
    ];

    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function commenter(): MorphTo
    {
        return $this->morphTo();
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('voice_notes')
            ->acceptsMimeTypes(['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/ogg'])
            ->useDisk('voice_notes');

        $this->addMediaCollection('attachments')
            ->useDisk('attachments');
    }

    public function voiceNote(): MorphMany
    {
        return $this->media()->where('collection_name', 'voice_notes');
    }

    public function scopeVisibleToDriver(Builder $query): Builder
    {
        return $query->where('is_visible_to_driver', true);
    }

    public function scopeInternalOnly(Builder $query): Builder
    {
        return $query->where('is_visible_to_driver', false);
    }
}
