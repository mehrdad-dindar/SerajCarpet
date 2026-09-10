<?php

namespace App\Models;

use App\Settings\ShiftSettings;
use App\Traits\Neshan;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class OptimizedRoute extends Model
{
    use HasFactory, Neshan;

    const MORNING_SHIFT = 1;
    const AFTERNOON_SHIFT = 2;

    protected $guarded = [];

    protected $casts = [
        'orders' => 'array',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * تعداد سفارش‌های راننده در شیفت جاری
     */
    public static function getOrdersCount($shift)
    {
        $driver = auth('driver')->user();
        if (!$driver) {
            return 0;
        }

        $optimizedRoute = $driver->optimizedRoutes()
            ->where('shift', $shift)
            ->first();

        if ($optimizedRoute && is_array($optimizedRoute->orders)) {
            return count($optimizedRoute->orders);
        }

        return 0;
    }

    /**
     * دریافت لیست مدل‌های سفارش بر اساس ترتیب بهینه‌شده
     */
    public function orders()
    {
        if (empty($this->orders) || !is_array($this->orders)) {
            return collect();
        }

        $validIds = array_filter(array_map('intval', $this->orders));
        if (empty($validIds)) {
            return collect();
        }

        return Order::whereIn('id', $validIds)
            ->whereDate('time_apply_status', Carbon::today())
            ->whereHas(
                'status',
                fn ($q) => $q->whereIn('name', [
                    OrderStatus::RESERVED,
                    OrderStatus::IN_COLLECTIVE_LIST,
                    OrderStatus::IN_DISTRIBUTION_LIST,
                    OrderStatus::REVISITING_DRIVER,
                ])
            )
            ->orderByRaw('FIELD(id, ' . implode(',', $validIds) . ')')
            ->get();
    }

    public function calculateRoute(array $driverIds): void
    {
        foreach ($driverIds as $driverId) {
            $driver = Driver::find($driverId);
            if (!$driver) {
                continue;
            }
            foreach (ShiftSettings::getTodayShifts() as $shift) {
                $this->processDriverOrdersForShift($driver, $shift);
            }
        }
    }

    private function processDriverOrdersForShift(Driver $driver, string $shift): void
    {
        $orders = $this->getOrders($driver, $shift);
        $this->updateOptimizedRoutes($driver, $orders, $shift);
    }

    private function getOrders(Driver $driver, string $shift)
    {
        if (!str_contains($shift, ' - ')) {
            return $driver->orders()
                ->whereDate('time_apply_status', Carbon::today())
                ->get();
        }

        $shiftTimeFrame = explode(' - ', $shift);
        return $driver->orders()
            ->whereDate('time_apply_status', Carbon::today())
            ->whereTime('time_apply_status', '>=', trim($shiftTimeFrame[0]))
            ->whereTime('time_apply_status', '<=', trim($shiftTimeFrame[1]))
            ->get();
    }

    private function updateOptimizedRoutes(Driver $driver, $orders, string $shift): void
    {
        if ($orders->count()) {
            $orderLocations = $this->processableOrders($orders);
            $orderIds = $orders->pluck('id')->toArray();

            // اگر سفارشات دارای لوکیشن بودند، فراخوانی TSP نشان
            if ($orderLocations->count() > 1) {
                try {
                    $waypoints = $this->salesman($orderLocations);
                    if (isset($waypoints->getData()->points)) {
                        $points = $waypoints->getData()->points;
                        $sortedOrders = $this->sortOrdersByIndex($orderLocations, $points);
                        $sortedIds = $sortedOrders->pluck('id')->filter()->toArray();
                        if (!empty($sortedIds)) {
                            $orderIds = $sortedIds;
                        }
                    }
                } catch (\Throwable $e) {
                    // در صورت خطای نشان، ترتیب عادی سفارشات حفظ می‌شود
                    info('Neshan TSP Error: ' . $e->getMessage());
                }
            }

            $driver->optimizedRoutes()->updateOrCreate(
                [
                    'driver_id' => $driver->id,
                    'shift'     => $shift,
                ],
                [
                    'orders'    => $orderIds,
                ]
            );
        } else {
            $driver->optimizedRoutes()
                ->where('shift', $shift)
                ->delete();
        }
    }

    private function processableOrders(Collection $orders)
    {
        return $orders->filter(fn ($order) => $this->isProcessable($order))
            ->values()
            ->map(fn ($order) => $this->transformOrder($order));
    }

    private function isProcessable($order): bool
    {
        return isset($order->address->latitude, $order->address->longitude)
            && !empty($order->address->latitude)
            && !empty($order->address->longitude);
    }

    private function transformOrder($order): array
    {
        return [
            'id'        => $order->id,
            'latitude'  => $order->address->latitude,
            'longitude' => $order->address->longitude,
        ];
    }

    public function sortOrdersByIndex($orders, $apiResponse)
    {
        array_shift($apiResponse);

        return collect($apiResponse)
            ->map(fn ($point) => $this->mapOrderToPoint($orders, $point))
            ->filter();
    }

    private function mapOrderToPoint($orders, $point)
    {
        $orderIndex = $point->index;

        if (!isset($orders[$orderIndex - 1])) {
            return null;
        }

        $order = Order::find($orders[$orderIndex - 1]['id']);
        if ($order && isset($point->location)) {
            $this->updateOrderAddressIfNeeded($order->address, $point->location);
        }

        return $order;
    }

    private function updateOrderAddressIfNeeded(?Address $address, $location): void
    {
        if ($address && isset($location[0], $location[1]) && $address->latitude !== $location[0]) {
            $address->updateAddressGeo($location);
        }
    }
}
