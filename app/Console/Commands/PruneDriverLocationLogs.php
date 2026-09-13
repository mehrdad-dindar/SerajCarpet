<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\DriverLocationLog;
use Illuminate\Console\Command;

class PruneDriverLocationLogs extends Command
{
    protected $signature = 'driver:prune-locations {--hours=48 : تعداد ساعت‌های نگهداری لاگ}';
    protected $description = 'پاکسازی خودکار رکوردهای خط سیر قدیمی رانندگان جهت مدیریت فضای دیتابیس';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $cutoff = now()->subHours($hours);

        $deleted = DriverLocationLog::where('created_at', '<', $cutoff)->delete();

        $this->info("تعداد {$deleted} رکورد خط سیر قدیمی‌تر از {$hours} ساعت گذشته حذف شدند.");

        return Command::SUCCESS;
    }
}
