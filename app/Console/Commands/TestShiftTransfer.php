<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\MoveOrdersToNextShift;
use App\Settings\ShiftSettings;
use Illuminate\Console\Command;

class TestShiftTransfer extends Command
{
    protected $signature = 'shift:move-now {endOfShift? : ساعت پایان شیفت مثل 13:00}';
    protected $description = 'اجرای فوری انتقال سفارشات شیفت بدون نیاز به انتظار برای کرون‌جاب';

    public function handle(ShiftSettings $settings): int
    {
        $endOfShift = $this->argument('endOfShift') ?? '23:59';
        $this->info("در حال اجرای انتقال سفارشات معوقه تا پایان ساعت {$endOfShift}...");

        $job = new MoveOrdersToNextShift($endOfShift);
        $job->handle($settings);

        $this->info('عملیات با موفقیت انجام شد. لاگ‌ها را در storage/logs/laravel.log بررسی کنید.');
        return Command::SUCCESS;
    }
}
