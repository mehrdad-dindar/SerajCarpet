<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\OptimizedRoute;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\User;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MoveOrdersToNextShift implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $endOfShift;
    public bool $force;

    public function __construct(string $endOfShift, bool $force = false)
    {
        $this->endOfShift = strlen($endOfShift) === 5 ? $endOfShift : substr($endOfShift, 0, 5);
        $this->force = $force;
    }

    public function failed(Exception $exception): void
    {
        Log::error('MoveOrdersToNextShift Failed: ' . $exception->getMessage(), [
            'endOfShift' => $this->endOfShift,
        ]);
    }

    public function handle(ShiftSettings $settings): int
    {
        if (! $this->force && ! ($settings->auto_move_enabled ?? true)) {
            Log::info('انتقال خودکار شیفت غیرفعال است.');
            return 0;
        }

        $orders = $this->getPendingOrders($settings);

        if ($orders->isEmpty()) {
            return 0;
        }

        $nextShiftStartAt = $this->getNextShiftStartAt($settings);

        if (! $nextShiftStartAt) {
            Log::error('امکان محاسبه شیفت بعدی وجود ندارد؛ بازه معتبری تعریف نشده است.');
            return 0;
        }

        $movedCount = 0;
        $affectedDriverIds = [];
        $systemUser = auth()->user() ?? User::first();

        DB::transaction(function () use ($orders, $nextShiftStartAt, $settings, $systemUser, &$movedCount, &$affectedDriverIds): void {
            foreach ($orders as $order) {
                // جلوگیری از ارسال تکی درخواست به API نشان درون حلقه
                $order->setUpdateDirection(false);
                $order->time_apply_status = $nextShiftStartAt;
                $order->save();

                if ($order->driver_id) {
                    $affectedDriverIds[] = (int) $order->driver_id;
                }

                if (! empty($settings->move_log_comment)) {
                    $order->comments()->create([
                        'body'           => $settings->move_log_comment . ' (ساعت جدید: ' . verta($nextShiftStartAt)->format('Y/m/d H:i') . ')',
                        'commenter_type' => $systemUser ? get_class($systemUser) : User::class,
                        'commenter_id'   => $systemUser?->id ?? 1,
                    ]);
                }

                $movedCount++;
            }
        });

        // محاسبه مجدد مسیر بهینه رانندگان به صورت تجمیعی پس از تراکنش
        $uniqueDriverIds = array_values(array_unique(array_filter($affectedDriverIds)));
        if (! empty($uniqueDriverIds)) {
            try {
                app(OptimizedRoute::class)->calculateRoute($uniqueDriverIds);
            } catch (\Throwable $e) {
                Log::warning('خطا در محاسبه مجدد مسیر نشان پس از جابجایی شیفت: ' . $e->getMessage());
            }
        }

        Log::info("تعداد {$movedCount} سفارش معوق با موفقیت به زمان {$nextShiftStartAt->toDateTimeString()} منتقل شدند.");

        return $movedCount;
    }

    private function getPendingOrders(ShiftSettings $settings): Collection
    {
        $statusIds = $settings->movable_status_ids ?? [];

        if (empty($statusIds)) {
            $statusIds = OrderStatus::whereIn('name', [
                OrderStatus::RESERVED,
                OrderStatus::IN_COLLECTIVE_LIST,
                OrderStatus::IN_DISTRIBUTION_LIST,
                OrderStatus::REVISITING_DRIVER,
            ])->pluck('id')->toArray();
        }

        $nowTehran = Carbon::now('Asia/Tehran');
        $todayStr = $nowTehran->toDateString();
        $endTimeWithSeconds = "{$this->endOfShift}:59";

        return Order::query()
            ->whereIn('status_id', $statusIds)
            ->whereNull('collected_at')
            ->where(function ($query) use ($todayStr, $endTimeWithSeconds): void {
                // پوشش سفارشات مانده از روزهای قبل به همراه سفارشات گذشته امروز
                $query->whereDate('time_apply_status', '<', $todayStr)
                    ->orWhere(function ($sub) use ($todayStr, $endTimeWithSeconds): void {
                        $sub->whereDate('time_apply_status', $todayStr)
                            ->whereTime('time_apply_status', '<=', $endTimeWithSeconds);
                    });
            })
            ->get();
    }

    private function getNextShiftStartAt(ShiftSettings $settings): ?Carbon
    {
        // ۱. بررسی شیفت‌های باقیمانده در روز جاری
        $todayShifts = ShiftSettings::getTodayShifts();
        $foundCurrent = false;

        foreach ($todayShifts as $startTime => $timeRange) {
            if ($foundCurrent) {
                return $this->parseTimeToCarbon(Carbon::today('Asia/Tehran'), (string) $startTime);
            }

            if (str_contains((string) $timeRange, $this->endOfShift)) {
                $foundCurrent = true;
            }
        }

        // ۲. جستجو در روزهای آینده (تا ۷ روز بعد) برای اولین شیفت معتبر
        $daysForward = max(1, (int) ($settings->days_forward ?? 1));

        for ($i = 1; $i <= max(7, $daysForward); $i++) {
            $targetDate = Carbon::today('Asia/Tehran')->addDays($i);
            $dayShifts = ShiftSettings::getDayShifts($targetDate->toDateString());

            if (! empty($dayShifts)) {
                foreach ($dayShifts as $shiftGroup) {
                    if (! empty($shiftGroup)) {
                        $firstStartTime = array_key_first($shiftGroup);
                        if ($firstStartTime !== null && $firstStartTime !== '') {
                            return $this->parseTimeToCarbon($targetDate, (string) $firstStartTime);
                        }
                    }
                }
            }
        }

        // فال‌بک پیش‌فرض: فردا ساعت ۰۹:۰۰ صبح به وقت تهران
        return Carbon::tomorrow('Asia/Tehran')->setTime(9, 0, 0);
    }

    private function parseTimeToCarbon(Carbon $date, string $time): Carbon
    {
        $parts = explode(':', $time);
        $hour = isset($parts[0]) && is_numeric($parts[0]) ? (int) $parts[0] : 9;
        $minute = isset($parts[1]) && is_numeric($parts[1]) ? (int) $parts[1] : 0;

        return $date->copy()->setTime($hour, $minute, 0);
    }
}
