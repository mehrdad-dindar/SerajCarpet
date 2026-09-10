<?php

declare(strict_types=1);

namespace App\Livewire\Driver;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Models\Driver;
use App\Models\OptimizedRoute;
use App\Models\Order;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('اتاق فرمان راننده')]
#[Layout('driver.layouts.app')]
class Panel extends Component
{
    use LivewireAlert;

    public string $driverStatus = 'active';
    public string $currentShift = '';
    public string $currentShiftTitle = '';
    public ?string $shiftEndTimestamp = null;

    public int $totalAssignedCount = 0;
    public int $collectedCount = 0;
    public int $deliveredCount = 0;
    public int $settledAmount = 0;
    public int $efficiencyRate = 0;

    public ?Order $nextOrder = null;

    public function mount(): void
    {
        $this->loadDashboardData();
    }

    public function loadDashboardData(): void
    {
        /** @var Driver|null $driver */
        $driver = auth('driver')->user();

        if (! $driver) {
            return;
        }

        $this->driverStatus = $driver->status ?: 'active';
        $this->currentShift = shiftSettings()->getCurrentShift();
        $this->currentShiftTitle = shiftSettings()->getCurrentShiftTitle();

        // ۱. محاسبه زمان دقیق پایان شیفت جهت تایمر معکوس
        $this->calculateShiftEndTime();

        // ۲. واکشی سفارش‌های مسیر بهینه شیفت جاری
        $optimizedRoute = $driver->optimizedRoutes()
            ->where('shift', $this->currentShift)
            ->first();

        $shiftOrders = collect();
        if ($optimizedRoute && is_array($optimizedRoute->orders)) {
            $shiftOrders = $optimizedRoute->orders();
        }

        $this->totalAssignedCount = $shiftOrders->count();

        // ۳. آمار عملکرد راننده در امروز
        $today = Carbon::today();

        $this->collectedCount = Order::query()
            ->where('driver_id', $driver->id)
            ->whereDate('collected_at', $today)
            ->count();

        $deliveredStatusId = OrderStatus::where('name', OrderStatusEnum::DELIVERED_AND_PAID->value)->value('id');

        $deliveredOrdersQuery = Order::query()
            ->where('driver_id', $driver->id)
            ->where('status_id', $deliveredStatusId)
            ->whereDate('updated_at', $today);

        $this->deliveredCount = $deliveredOrdersQuery->count();
        $this->settledAmount = (int) $deliveredOrdersQuery->sum('total');

        // ۴. درصد راندمان شیفت
        $completedCount = $this->collectedCount + $this->deliveredCount;
        $allTasksCount = max(1, $this->totalAssignedCount);
        $this->efficiencyRate = (int) min(100, round(($completedCount / $allTasksCount) * 100));

        // ۵. استخراج اولین توقف اولویت‌دار (سفارش بعدی در مسیر)
        $this->nextOrder = $shiftOrders->first(function (Order $order) use ($deliveredStatusId) {
            return $order->status_id !== $deliveredStatusId
                && $order->status?->name !== OrderStatusEnum::CARPETS_RECEIVED->value;
        });
    }

    private function calculateShiftEndTime(): void
    {
        if (blank($this->currentShift) || ! str_contains($this->currentShift, ' - ')) {
            $this->shiftEndTimestamp = null;
            return;
        }

        [, $endTime] = explode(' - ', $this->currentShift);
        $endTime = trim($endTime);

        if (strlen($endTime) === 5) {
            $endTime .= ':00';
        }

        $endDateTime = Carbon::today()->setTimeFromTimeString($endTime);

        // اگر ساعت پایان شیفت گذشته باشد، تایمر صفر خواهد بود
        $this->shiftEndTimestamp = $endDateTime->toIso8601String();
    }

    /**
     * تغییر وضعیت حضور راننده در خط (آنلاین / استراحت / آفلاین)
     */
    public function updateDriverStatus(string $status): void
    {
        $allowedStatuses = ['active', 'break', 'offline'];

        if (! in_array($status, $allowedStatuses, true)) {
            return;
        }

        /** @var Driver|null $driver */
        $driver = auth('driver')->user();

        if (! $driver) {
            return;
        }

        DB::transaction(function () use ($driver, $status) {
            $driver->update([
                'status' => $status,
            ]);
        });

        $this->driverStatus = $status;

        $message = match ($status) {
            'active'  => 'وضعیت شما: آنلاین (آماده پذیرش ماموریت)',
            'break'   => 'وضعیت شما: در حال استراحت / ناهار',
            'offline' => 'وضعیت شما: آفلاین (پایان کار)',
            default   => 'وضعیت بروزرسانی شد',
        };

        $this->alert('success', $message, [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }

    public function render(): View
    {
        return view('livewire.driver.panel');
    }
}
