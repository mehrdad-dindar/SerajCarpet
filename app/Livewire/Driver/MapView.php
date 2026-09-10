<?php

declare(strict_types=1);

namespace App\Livewire\Driver;

use App\Models\Driver;
use App\Models\OptimizedRoute;
use App\Settings\ShiftSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('نقشه مسیر تردد')]
#[Layout('driver.layouts.app')]
class MapView extends Component
{
    public string $currentShift = '';
    public array $routeOrders = [];

    public function mount(): void
    {
        $this->currentShift = shiftSettings()->getCurrentShift();
        $this->loadDriverRoute();
    }

    public function loadDriverRoute(): void
    {
        /** @var Driver|null $driver */
        $driver = auth('driver')->user();

        if (! $driver) {
            return;
        }

        $optimizedRoute = $driver->optimizedRoutes()
            ->where('shift', $this->currentShift)
            ->first();

        if ($optimizedRoute && is_array($optimizedRoute->orders)) {
            $this->routeOrders = $optimizedRoute->orders()->toArray();
        }
    }

    public function render(): View
    {
        return view('livewire.driver.map-view');
    }
}
