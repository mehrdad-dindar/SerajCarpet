<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Spatie\Activitylog\Models\Activity;

class ShiftStatsOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $statusIds = OrderStatus::whereIn('name', [
            OrderStatus::IN_COLLECTIVE_LIST,
            OrderStatus::IN_DISTRIBUTION_LIST,
            OrderStatus::REVISITING_DRIVER,
        ])->pluck('id');

        // سفارشات امروز که ساعت شیفت آن‌ها گذشته ولی جمع‌آوری نشده‌اند
        $pendingOverdue = Order::query()
            ->whereDate('time_apply_status', Carbon::today())
            ->whereTime('time_apply_status', '<', now()->toTimeString())
            ->whereIn('status_id', $statusIds)
            ->whereNull('collected_at')
            ->count();

        // سفارشاتی که در ۲۴ ساعت اخیر زمان شیفت آن‌ها جابجا شده است
        $transferredToday = Activity::query()
            ->where('log_name', 'order')
            ->whereDate('created_at', Carbon::today())
            ->whereNotNull('properties->attributes->time_apply_status')
            ->whereNotNull('properties->old->time_apply_status')
            ->count();

        // کل سفارشات برنامه‌ریزی شده برای امروز
        $totalToday = Order::query()
            ->whereDate('time_apply_status', Carbon::today())
            ->count();

        // سفارشات با موفقیت تحویل‌گرفته شده امروز
        $collectedToday = Order::query()
            ->whereDate('collected_at', Carbon::today())
            ->count();

        $collectionRate = $totalToday > 0 ? round(($collectedToday / $totalToday) * 100) : 100;

        return [
            Stat::make('سفارشات معوقه (در انتظار جابجایی)', $pendingOverdue . ' سفارش')
                ->description('سفارشاتی که در شیفت جاری انجام نشده‌اند')
                ->descriptionIcon('heroicon-m-clock')
                ->color($pendingOverdue > 0 ? 'warning' : 'success'),

            Stat::make('سفارشات منتقل‌شده امروز', $transferredToday . ' جابجایی')
                ->description('انتقال به شیفت‌های بعدی')
                ->descriptionIcon('heroicon-m-arrow-path-rounded-square')
                ->color('primary'),

            Stat::make('راندمان جمع‌آوری شیفت‌ها', $collectionRate . '٪')
                ->description("{$collectedToday} از {$totalToday} سفارش جمع‌آوری شده")
                ->descriptionIcon('heroicon-m-check-badge')
                ->color($collectionRate >= 80 ? 'success' : ($collectionRate >= 50 ? 'warning' : 'danger')),
        ];
    }
}
