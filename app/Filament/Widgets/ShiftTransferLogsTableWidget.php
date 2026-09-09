<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use App\Models\OrderStatus;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Spatie\Activitylog\Models\Activity;

class ShiftTransferLogsTableWidget extends BaseWidget
{
    protected static ?string $heading = 'تاریخچه و گزارش انتقال شیفت سفارشات';
    protected static ?int $sort = 3;
    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Activity::query()
                    ->where('log_name', 'order')
                    ->whereNotNull('properties->attributes->time_apply_status')
                    ->whereNotNull('properties->old->time_apply_status')
                    ->with(['causer'])
                    ->latest()
            )
            ->columns([
                Tables\Columns\TextColumn::make('subject_id')
                    ->label('شماره سفارش')
                    ->prefix('#')
                    ->url(fn (Activity $record) => $record->subject_id
                        ? route('filament.admin.resources.orders.edit', $record->subject_id)
                        : null)
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->color('primary'),

                Tables\Columns\TextColumn::make('customer_info')
                    ->label('مشتری')
                    ->getStateUsing(function (Activity $record) {
                        $order = Order::find($record->subject_id);
                        return $order?->customer ? "{$order->customer->name} ({$order->customer->phone})" : '---';
                    }),

                Tables\Columns\TextColumn::make('driver_info')
                    ->label('راننده')
                    ->badge()
                    ->color('gray')
                    ->getStateUsing(function (Activity $record) {
                        $order = Order::find($record->subject_id);
                        return $order?->driver?->name ?? 'بدون راننده';
                    }),

                Tables\Columns\TextColumn::make('shift_change')
                    ->label('جابجایی شیفت (قبلی ⬅️ جدید)')
                    ->formatStateUsing(function ($state, Activity $record) {
                        $oldTime = $record->properties['old']['time_apply_status'] ?? null;
                        $newTime = $record->properties['attributes']['time_apply_status'] ?? null;

                        $oldStr = $oldTime ? verta($oldTime)->format('Y/m/d (H:i)') : 'نامشخص';
                        $newStr = $newTime ? verta($newTime)->format('Y/m/d (H:i)') : 'نامشخص';

                        return new HtmlString(<<<HTML
                            <div class="flex items-center gap-1.5 text-xs">
                                <span class="text-rose-500 line-through">{$oldStr}</span>
                                <span class="text-gray-400">⬅️</span>
                                <span class="font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 px-2 py-0.5 rounded-md">{$newStr}</span>
                            </div>
                        HTML);
                    }),

                Tables\Columns\TextColumn::make('causer.name')
                    ->label('انتقال‌دهنده')
                    ->default('سیستم خودکار (Cron/Job)')
                    ->badge()
                    ->color(fn ($state) => $state === 'سیستم خودکار (Cron/Job)' ? 'warning' : 'info'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('زمان ثبت لاگ')
                    ->jalaliDateTime('Y/m/d - H:i:s')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('created_at')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from_date')->label('از تاریخ')->jalali(),
                        \Filament\Forms\Components\DatePicker::make('to_date')->label('تا تاریخ')->jalali(),
                    ])
                    ->query(function (Builder $query, array $data) {
                        return $query
                            ->when($data['from_date'], fn ($q) => $q->whereDate('created_at', '>=', $data['from_date']))
                            ->when($data['to_date'], fn ($q) => $q->whereDate('created_at', '<=', $data['to_date']));
                    }),
            ])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('هیچ لاگی از جابجایی شیفت‌ها ثبت نشده است.');
    }
}
