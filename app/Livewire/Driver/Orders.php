<?php

declare(strict_types=1);

namespace App\Livewire\Driver;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Models\Driver;
use App\Models\Order;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('ماموریت‌های شیفت - مسیر مرتب‌شده')]
#[Layout('driver.layouts.app')]
class Orders extends Component
{
    public string $shift = '';
    public string $shiftTitle = '';
    public Collection $orderedMissions;

    public function mount(): void
    {
        $this->orderedMissions = collect();
        $this->refreshOrderList();
    }

    /**
     * به محض تغییر وضعیت هر سفارش، این متد بلادرنگ اجرا شده و سفارش تکمیل‌شده را حذف می‌کند
     */
    #[On('refreshOrderList')]
    public function refreshOrderList(): void
    {
        $this->shift = shiftSettings()->getCurrentShift();
        $this->shiftTitle = shiftSettings()->getCurrentShiftTitle();

        $this->loadOptimizedMissions();
    }

    public function loadOptimizedMissions(): void
    {
        /** @var Driver|null $driver */
        $driver = auth('driver')->user();

        if (! $driver) {
            $this->orderedMissions = collect();
            return;
        }

        // فقط سفارشاتی که در صف انجام هستند نمایش داده شوند
        // (سفارشات تحویل‌شده، دریافت‌شده یا مراجعه‌مجدد خودکار حذف می‌شوند)
        $activePendingStatuses = [
            OrderStatusEnum::RESERVED->value,
            OrderStatusEnum::IN_COLLECTIVE_LIST->value,
            OrderStatusEnum::IN_DISTRIBUTION_LIST->value,
        ];

        $opRoute = $driver->optimizedRoutes()
            ->where('shift', $this->shift)
            ->first();

        if ($opRoute && is_array($opRoute->orders) && ! empty($opRoute->orders)) {
            $validIds = array_filter(array_map('intval', $opRoute->orders));

            $this->orderedMissions = Order::query()
                ->whereIn('id', $validIds)
                ->whereDate('time_apply_status', Carbon::today())
                ->whereHas('status', fn ($q) => $q->whereIn('name', $activePendingStatuses))
                ->with(['customer.driverVisibleBadges', 'customer.driverVisibleComments', 'address', 'status', 'comments'])
                ->orderByRaw('FIELD(id, ' . implode(',', $validIds) . ')')
                ->get();
        } else {
            $this->orderedMissions = $driver->orders()
                ->whereDate('time_apply_status', Carbon::today())
                ->whereHas('status', fn ($q) => $q->whereIn('name', $activePendingStatuses))
                ->with(['customer.driverVisibleBadges', 'customer.driverVisibleComments', 'address', 'status', 'comments'])
                ->get();
        }
    }

    public function render(): View
    {
        return view('livewire.driver.orders');
    }
}
