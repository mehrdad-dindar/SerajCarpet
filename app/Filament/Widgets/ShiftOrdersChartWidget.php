<?php

namespace App\Filament\Widgets;

use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Spatie\Activitylog\Models\Activity;

class ShiftOrdersChartWidget extends ChartWidget
{
    protected static ?string $heading = 'تحلیل روند جابجایی سفارشات شیفت‌ها (۷ روز گذشته)';
    protected static ?int $sort = 2;
    protected int | string | array $columnSpan = 'full';

    protected function getData(): array
    {
        $days = 7;
        $labels = [];
        $transfersData = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $labels[] = verta($date)->format('l (d F)');

            // شمارش جابجایی‌های ثبت شده در آن روز
            $count = Activity::query()
                ->where('log_name', 'order')
                ->whereDate('created_at', $date)
                ->whereNotNull('properties->attributes->time_apply_status')
                ->whereNotNull('properties->old->time_apply_status')
                ->count();

            $transfersData[] = $count;
        }

        return [
            'datasets' => [
                [
                    'label' => 'تعداد سفارشات منتقل‌شده به شیفت بعد',
                    'data' => $transfersData,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                    'fill' => true,
                    'tension' => 0.4,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
            ],
        ];
    }
}
