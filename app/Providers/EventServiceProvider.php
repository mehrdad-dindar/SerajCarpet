<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\OrderLogCreated;
use App\Events\OrderReceivedByDriver;
use App\Listeners\SuccessfulOrderReceivedSMSToCustomer;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use MehrdadDindar\FilamentPorsline\Listeners\SendSurveySmsAfterDelivery;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        OrderLogCreated::class => [
            SendSurveySmsAfterDelivery::class,
        ],
        OrderReceivedByDriver::class => [
            SuccessfulOrderReceivedSMSToCustomer::class,
        ],
    ];

    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
