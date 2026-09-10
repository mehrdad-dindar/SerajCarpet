<?php

declare(strict_types=1);

namespace App\Livewire\Driver;

use App\Models\Driver;
use App\Models\OptimizedRoute;
use App\Models\Order;
use App\Settings\ShiftSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('ماموریت‌های شیفت - مسیر مرتب‌شده')]
#[Layout('driver.layouts.app')]
class Orders extends Component
{
    public string $shift = '';
    public string $shiftTitle = '';
    public Collection $orderedMissions;

    protected $listeners = ['refreshOrderList' => '$refresh'];

    public function mount(): void
    {
        $this->shift = shiftSettings()->getCurrentShift();
        $this->shiftTitle = shiftSettings()->getCurrentShiftTitle();
        $this->orderedMissions = collect();

        $this->loadOptimizedMissions();
    }

    public function loadOptimizedMissions(): void
    {
        /** @var Driver|null $driver */
        $driver = auth('driver')->user();

        if (! $driver) {
            return;
        }

        $opRoute = $driver->optimizedRoutes()
            ->where('shift', $this->shift)
            ->first();

        if ($opRoute && is_array($opRoute->orders)) {
            $this->orderedMissions = $opRoute->orders();
        } else {
            // در صورت عدم تولید روت TSP، سفارشات روز راننده واکشی می‌شوند
            $this->orderedMissions = $driver->orders()
                ->whereDate('time_apply_status', now()->toDateString())
                ->with(['customer', 'address', 'status'])
                ->get();
        }
    }

    public function render(): View
    {
        return view('livewire.driver.orders');
    }

    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => verta($value)->format('d F Y - H:i'),
        );
    }
}
