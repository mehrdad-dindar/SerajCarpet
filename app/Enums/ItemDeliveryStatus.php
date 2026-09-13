<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum ItemDeliveryStatus: string implements HasLabel, HasColor, HasIcon
{
    case WAITING_WASH        = 'waiting_wash';        // در انتظار شستشو
    case READY_FOR_DELIVERY  = 'ready_for_delivery';  // شسته شده و آماده تحویل
    case DELIVERED           = 'delivered';           // تحویل مشتری شد
    case DELAYED_IN_FACTORY  = 'delayed_in_factory';  // مانده در کارخانه (کسری / نیازمند رفو)

    public function getLabel(): string
    {
        return match ($this) {
            self::WAITING_WASH       => 'در انتظار شستشو',
            self::READY_FOR_DELIVERY => 'آماده تحویل',
            self::DELIVERED          => 'تحویل مشتری شد',
            self::DELAYED_IN_FACTORY => 'مانده در کارخانه (کسری/رفو)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::WAITING_WASH       => 'gray',
            self::READY_FOR_DELIVERY => 'warning',
            self::DELIVERED          => 'success',
            self::DELAYED_IN_FACTORY => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::WAITING_WASH       => 'heroicon-m-clock',
            self::READY_FOR_DELIVERY => 'heroicon-m-truck',
            self::DELIVERED          => 'heroicon-m-check-badge',
            self::DELAYED_IN_FACTORY => 'heroicon-m-exclamation-triangle',
        };
    }
}
