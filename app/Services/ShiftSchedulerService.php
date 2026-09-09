<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\MoveOrdersToNextShift;
use App\Settings\ShiftSettings;
use Illuminate\Console\Scheduling\Schedule;

class ShiftSchedulerService
{
    public function registerSchedules(Schedule $schedule): void
    {
        $shiftSettings = app(ShiftSettings::class);
        $shifts = $shiftSettings->shifts ?? [];

        if (empty($shifts)) {
            return;
        }

        foreach ($shifts as $shift) {
            if (! is_array($shift) || ! isset($shift['day'])) {
                continue;
            }

            // تبدیل روز تقویم ورتا (۰=شنبه ... ۶=جمعه) به روز استاندارد کران (۰=یکشنبه ... ۶=شنبه)
            $vertaDay = (int) $shift['day'];
            $cronDay = ($vertaDay + 6) % 7;

            $shiftHours = array_merge(
                $shift['morning_shift_hours'] ?? [],
                $shift['afternoon_shift_hours'] ?? []
            );

            foreach ($shiftHours as $hour) {
                $endOfShift = $this->getEndOfShift($hour);

                if (! $endOfShift) {
                    continue;
                }

                // اجرای مستقیم و همگام بر روی هاست اشتراکی
                $schedule->call(function () use ($endOfShift): void {
                    $job = new MoveOrdersToNextShift($endOfShift);
                    $job->handle(app(ShiftSettings::class));
                })
                    ->timezone('Asia/Tehran')
                    ->days([$cronDay])
                    ->at($endOfShift)
                    ->name("shift_auto_move_{$cronDay}_{$endOfShift}");
            }
        }
    }

    private function getEndOfShift(array $shiftHours): ?string
    {
        $endKeys = array_filter($shiftHours, function ($value, $key): bool {
            return str_ends_with((string) $key, 'end') && filled($value);
        }, ARRAY_FILTER_USE_BOTH);

        if (empty($endKeys)) {
            return null;
        }

        $time = (string) array_values($endKeys)[0];

        return strlen($time) === 5 ? $time : substr($time, 0, 5);
    }
}
