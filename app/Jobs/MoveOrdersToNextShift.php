<?php

namespace App\Jobs;

use App\Jobs\SendSmsJob;
use App\Models\Comment;
use App\Models\Order;
use App\Models\User;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class MoveOrdersToNextShift implements ShouldQueue
{
    use Queueable;

    public string $endOfShift;
    public array $timeSlots = [];

    public function __construct(string $endOfShift)
    {
        $this->endOfShift = $endOfShift;
    }

    public function failed(Exception $exception): void
    {
        Log::error('MoveOrdersToNextShift Failed: ' . $exception->getMessage());
    }

    public function handle(ShiftSettings $settings): void
    {
        if (!$settings->auto_move_enabled) {
            Log::info('انتقال خودکار شیفت توسط ادمین غیرفعال است.');
            return;
        }

        $this->timeSlots = ShiftSettings::getTodayShifts();
        $orders = $this->getPendingOrders($settings);

        if ($orders->isNotEmpty()) {
            $this->moveOrdersToNextShift($orders, $settings);
            Log::info("تعداد {$orders->count()} سفارش به شیفت بعدی منتقل شدند.");
        }
    }

    private function getPendingOrders(ShiftSettings $settings)
    {
        $statusIds = $settings->movable_status_ids;

        if (empty($statusIds)) {
            return collect();
        }

        return Order::query()
            ->whereDate('time_apply_status', Carbon::today())
            ->whereTime('time_apply_status', '<=', $this->endOfShift)
            ->whereIn('status_id', $statusIds)
            ->whereNull('collected_at')
            ->with(['customer'])
            ->get();
    }

    private function moveOrdersToNextShift($orders, ShiftSettings $settings): void
    {
        $nextShiftStartAt = $this->getNextShiftStartAt($settings);

        if (!$nextShiftStartAt) {
            return;
        }

        // تعیین کاربر ثبت‌کننده (کاربر لاگین‌شده یا اولین ادمین سیستم جهت رعایت محدودیت دیتابیس)
        $systemUser = auth()->user() ?? User::first();

        foreach ($orders as $order) {
            $order->update([
                'time_apply_status' => $nextShiftStartAt,
            ]);

            // ثبت دیدگاه سیستمی در تاریخچه سفارش
            if (!empty($settings->move_log_comment)) {
                $order->comments()->create([
                    'body'           => $settings->move_log_comment . " (ساعت جدید: " . verta($nextShiftStartAt)->format('Y/m/d H:i') . ")",
                    'commenter_type' => $systemUser ? get_class($systemUser) : 'App\Models\User',
                    'commenter_id'   => $systemUser?->id ?? 1,
                ]);
            }

            // ارسال پیامک به مشتری در صورت فعال بودن
            if ($settings->send_sms_on_move && $settings->sms_pattern_code && $order->customer?->phone) {
                try {
                    SendSmsJob::dispatch(
                        $order->customer->phone,
                        (int) $settings->sms_pattern_code,
                        [
                            $order->customer->name ?? 'مشتری گرامی',
                            verta($nextShiftStartAt)->format('Y/m/d'),
                            verta($nextShiftStartAt)->format('H:i'),
                        ]
                    );
                } catch (\Throwable $e) {
                    Log::warning('خطا در ارسال پیامک انتقال شیفت: ' . $e->getMessage());
                }
            }
        }
    }

    private function getNextShiftStartAt(ShiftSettings $settings): ?Carbon
    {
        $nextKey = null;
        $found = false;

        foreach ($this->timeSlots as $key => $value) {
            if ($found) {
                $nextKey = $key;
                break;
            }
            if (str_contains($value, $this->endOfShift)) {
                $found = true;
            }
        }

        if ($nextKey !== null) {
            [$hour, $minute] = explode(':', $nextKey);
            return Carbon::today()->setTime((int) $hour, (int) $minute);
        }

        $daysForward = $settings->days_forward ?: 1;
        $targetDate = Carbon::today()->addDays($daysForward);
        $targetShifts = ShiftSettings::getDayShifts($targetDate->toDateString());

        if (!empty($targetShifts)) {
            $firstGroup = reset($targetShifts);
            $firstShiftKey = array_key_first($firstGroup);
            [$hour, $minute] = explode(':', $firstShiftKey);
            return $targetDate->setTime((int) $hour, (int) $minute);
        }

        return $targetDate->setTime(8, 0);
    }
}
