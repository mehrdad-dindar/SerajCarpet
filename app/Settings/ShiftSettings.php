<?php

namespace App\Settings;

use Carbon\Carbon;
use Spatie\LaravelSettings\Settings;

class ShiftSettings extends Settings
{
    public array $shifts = [];

    // فیلدهای جدید تنظیمات انتقال سفارشات
    public bool $auto_move_enabled = true;
    public array $movable_status_ids = [];
    public int $days_forward = 1;
    public bool $send_sms_on_move = false;
    public ?string $sms_pattern_code = null;
    public ?string $move_log_comment = 'انتقال خودکار به شیفت بعدی به دلیل پایان زمان شیفت قبلی';

    public static function group(): string
    {
        return 'shift';
    }

    public function getCurrentShift(): string
    {
        $currentTime = date('H:i:s');
        $shifts = self::getShiftHoursToArray(self::getDay(Carbon::today()));
        foreach ($shifts as $range) {
            [$rangeStart, $rangeEnd] = explode(' - ', $range);

            if ($currentTime >= $rangeStart && $currentTime <= $rangeEnd) {
                return $range;
            }
        }
        return "";
    }

    public function getCurrentShiftTitle(): string
    {
        $currentTime = date('H:i:s');
        $shifts = self::getShiftHours(self::getDay(Carbon::today()));
        foreach ($shifts as $key => $hourRanges) {
            foreach ($hourRanges as $range) {
                [$rangeStart, $rangeEnd] = explode(' - ', $range);
                if ($currentTime >= $rangeStart && $currentTime <= $rangeEnd) {
                    return $key. " ($rangeStart - $rangeEnd)";
                }
            }
        }
        return "";
    }

    public static function getDayShifts(string $date): array
    {
        return self::getShiftHours(self::getDay($date));
    }

    private static function getShiftHours(int $getDay): array
    {
        $shifts = shiftSettings()->shifts ?? [];
        if (!isset($shifts[$getDay])) {
            return [];
        }
        return self::transformShiftArray($shifts[$getDay]);
    }

    private static function transformShiftArray($shiftArray): array
    {
        $result = [];

        $shiftMapping = [
            'morning_shift_hours' => 'شیفت صبح',
            'afternoon_shift_hours' => 'شیفت عصر',
        ];

        foreach ($shiftMapping as $key => $translatedKey) {
            if (isset($shiftArray[$key])) {
                $result[$translatedKey] = [];

                foreach ($shiftArray[$key] as $shift) {
                    $startTimeKey = array_key_exists('morning_start', $shift) ? 'morning_start' : 'afternoon_start';
                    $endTimeKey = array_key_exists('morning_end', $shift) ? 'morning_end' : 'afternoon_end';

                    $startTime = ($shift[$startTimeKey] ?? '08:00') . ':00';
                    $endTime = $shift[$endTimeKey] ?? '14:00';
                    $result[$translatedKey][$startTime] = "{$shift[$startTimeKey]} - $endTime";
                }
            }
        }

        return $result;
    }

    private static function getDay(string|Carbon $date): int
    {
        return verta($date)->dayOfWeek;
    }

    public static function getTodayShifts(): array
    {
        return self::getShiftHoursToArray(self::getDay(Carbon::today()));
    }

    public static function getTomorrowShifts(): array
    {
        return self::getShiftHoursToArray(self::getDay(Carbon::tomorrow()));
    }

    private static function getShiftHoursToArray(int $getDay): array
    {
        $shifts = shiftSettings()->shifts ?? [];
        if (!isset($shifts[$getDay])) {
            return [];
        }
        $allShifts = $shifts[$getDay];
        unset($allShifts['day']);
        $result = [];

        foreach ($allShifts as $shiftGroup) {
            if (is_array($shiftGroup)) {
                foreach ($shiftGroup as $shift) {
                    $startTimeKey = array_key_exists('morning_start', $shift) ? 'morning_start' : 'afternoon_start';
                    $endTimeKey = array_key_exists('morning_end', $shift) ? 'morning_end' : 'afternoon_end';

                    $startTime = ($shift[$startTimeKey] ?? '08:00') . ':00';
                    $endTime = ($shift[$endTimeKey] ?? '14:00') . ':00';
                    $result[$startTime] = "$startTime - $endTime";
                }
            }
        }

        return $result;
    }
}
