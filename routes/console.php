<?php

use App\Services\ShiftSchedulerService;
use Illuminate\Support\Facades\Schedule;

// رجیستر کردن خودکار جاب‌های جابجایی شیفت
app(ShiftSchedulerService::class)->registerSchedules(Schedule::getFacadeRoot());

// پاکسازی جاب‌های شکست خورده قدیمی
Schedule::command('queue:prune-failed --hours=48')->daily();
Schedule::command('driver:prune-locations --hours=48')->daily();
