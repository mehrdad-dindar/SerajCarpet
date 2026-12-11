<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\CallService;
use Hashids\Hashids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Customer extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    protected $guarded = [];

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function ($model): void {
            $model->id_name = $model->generateIdName($model->phone, $model->name);
        });

        // اتصال خودکار لاگ‌های تماس ناشناس گذشته به مشتری جدید
        static::saved(function (Customer $customer): void {
            $phones = array_filter([$customer->phone, $customer->phone2]);
            if (! empty($phones)) {
                CallLog::whereNull('customer_id')
                    ->where(function ($query) use ($phones): void {
                        $query->whereIn('caller_id', $phones);
                        foreach ($phones as $phone) {
                            $shortNumber = ltrim($phone, '0');
                            $query->orWhere('caller_id', 'like', "%{$shortNumber}%");
                        }
                    })
                    ->update(['customer_id' => $customer->id]);
            }
        });
    }
    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            /** @var CallService $callService */
            $callService = app(CallService::class);

            if (filled($customer->phone)) {
                $customer->phone = $callService->normalizePhoneNumber($customer->phone) ?? $customer->phone;
            }

            if (filled($customer->phone2)) {
                $customer->phone2 = $callService->normalizePhoneNumber($customer->phone2) ?? $customer->phone2;
            }
        });
    }

    private function generateIdName(?string $phone, ?string $name): string
    {
        return trim(($phone ?? '') . ' ' . ($name ?? ''));
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class, 'customer_id');
    }

    public function tokens(): MorphMany
    {
        return $this->morphMany(Token::class, 'tokenable');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    public function getHashedId(): string
    {
        return (new Hashids('', 6))->encode($this->id);
    }

    /**
     * کامنت‌هایی که این مشتری خودش ثبت کرده است
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commenter');
    }

    /**
     * کامنت‌ها و یادداشت‌های مدیریتی ثبت‌شده درباره این مشتری
     */
    public function adminComments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->latest('id');
    }

    /**
     * کامنت‌های مدیریتی مشتری که اجازه رویت به راننده را دارند
     */
    public function driverVisibleComments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')
            ->where('is_visible_to_driver', true)
            ->latest('id');
    }

    /**
     * تمامی نشان‌ها (Badges) الصاق‌شده به این مشتری
     */
    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class, 'badge_customer')->withTimestamps();
    }

    /**
     * نشان‌های مجاز برای مشاهده راننده
     */
    public function driverVisibleBadges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class, 'badge_customer')
            ->where('badges.is_visible_to_driver', true)
            ->withTimestamps();
    }

    public function invoices(): HasManyThrough
    {
        return $this->hasManyThrough(
            Invoice::class,
            Order::class,
            'customer_id',
            'order_id',
            'id',
            'id'
        );
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'customer_id');
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }
}
