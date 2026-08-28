<?php

use App\Services\ShiftSchedulerService;
use Illuminate\Support\Facades\Schedule;

// ۱. رجیستر کردن خودکار جاب‌های جابجایی شیفت
app(ShiftSchedulerService::class)->registerSchedules(Schedule::getFacadeRoot());

// ۲. تمیزکاری خودکار لاگ‌ها و جاب‌های قدیمی (اختیاری)
Schedule::command('queue:prune-failed --hours=48')->daily();
