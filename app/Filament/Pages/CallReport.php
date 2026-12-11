<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Widgets\CallReportWidget;
use App\Models\CallLog;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class CallReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-phone-arrow-up-right';
    protected static ?string $navigationGroup = 'Management';
    protected static ?string $navigationLabel = 'گزارش تماس‌ها و مکالمات';
    protected static ?string $title = 'مرکز پایش و ضبط مکالمات ایزابل';
    protected static ?int $navigationSort = 5;

    protected static string $view = 'filament.pages.call-report';

    protected function getHeaderWidgets(): array
    {
        return [
            CallReportWidget::class,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CallLog::query()->with('customer')->latest('id'))
            ->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('caller_id')
                    ->label('شماره تماس‌گیرنده')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('شماره تماس کپی شد')
                    ->fontFamily('mono')
                    ->weight('bold'),

                TextColumn::make('customer.name')
                    ->label('نام مشتری')
                    ->getStateUsing(function (CallLog $record): string {
                        if ($record->customer) {
                            return (string) ($record->customer->name ?? 'بدون نام');
                        }

                        // استعلام هوشمند در صورت ثبت مشتری بعد از تماس
                        $phone = $record->caller_id;
                        $customer = \App\Models\Customer::where('phone', $phone)
                            ->orWhere('phone2', $phone)
                            ->orWhere('phone', 'like', '%' . substr($phone, -8))
                            ->first();

                        if ($customer) {
                            // ذخیره ارجاع جهت اصلاح دائمی رکورد
                            $record->updateQuietly(['customer_id' => $customer->id]);
                            return (string) ($customer->name ?? 'بدون نام');
                        }

                        return 'مشتری ناشناس / جدید';
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('customer', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                            ->orWhere('caller_id', 'like', "%{$search}%");
                    })
                    ->color(fn (CallLog $record): string => $record->customer_id ? 'primary' : 'gray')
                    ->url(fn (CallLog $record): ?string => $record->customer_id
                        ? CustomerResource::getUrl('edit', ['record' => $record->customer_id])
                        : null),

                TextColumn::make('did')
                    ->label('خط ورودی')
                    ->default('خط اصلی')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->fontFamily('mono'),

                TextColumn::make('extension')
                    ->label('داخلی پاسخگو')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),

                TextColumn::make('type')
                    ->label('نوع تماس')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'inbound'  => 'ورودی موفق',
                        'outbound' => 'خروجی',
                        'missed'   => 'بی‌پاسخ / از دست رفته',
                        default    => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'inbound'  => 'success',
                        'outbound' => 'info',
                        'missed'   => 'danger',
                        default    => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'inbound'  => 'heroicon-m-arrow-down-left',
                        'outbound' => 'heroicon-m-arrow-up-right',
                        'missed'   => 'heroicon-m-phone-x-mark',
                        default    => 'heroicon-m-phone',
                    }),

                TextColumn::make('duration')
                    ->label('مدت مکالمه')
                    ->formatStateUsing(function ($state): string {
                        $seconds = (int) $state;
                        if ($seconds <= 0) {
                            return '---';
                        }
                        return gmdate($seconds >= 3600 ? 'H:i:s' : 'i:s', $seconds);
                    })
                    ->fontFamily('mono')
                    ->alignCenter(),

                TextColumn::make('created_at')
                    ->label('زمان ثبت تماس')
                    ->jalaliDateTime('Y/m/d - H:i:s')
                    ->sortable(),

                TextColumn::make('recording_file')
                    ->label('شنود مکالمه')
                    ->alignCenter()
                    ->formatStateUsing(function (?string $state, CallLog $record): HtmlString {
                        if (blank($state)) {
                            return new HtmlString('<span class="text-xs text-gray-400 dark:text-gray-500 font-sans">فاقد ضبط</span>');
                        }
                        $disk = Storage::disk((string) config('services.voip.recording_disk', 'local'));
                        if (! $disk->exists($state)) {
                            return new HtmlString('<span class="text-xs text-rose-500 font-sans">فایل یافت نشد</span>');
                        }

                        $streamUrl = route('voip.recordings.stream', ['callLog' => $record->id]);

                        return new HtmlString(<<<HTML
                            <div class="flex items-center justify-center py-1">
                                <audio controls preload="none" class="h-8 w-44 rounded-lg shadow-sm">
                                    <source src="{$streamUrl}">
                                    مرورگر پشتیبانی نمی‌کند.
                                </audio>
                            </div>
                        HTML);
                    }),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('نوع تماس')
                    ->options([
                        'inbound'  => 'ورودی موفق',
                        'outbound' => 'خروجی',
                        'missed'   => 'بی‌پاسخ (Missed)',
                    ]),

                TernaryFilter::make('has_recording')
                    ->label('فایل ضبط مکالمه')
                    ->placeholder('همه تماس‌ها')
                    ->trueLabel('فقط تماس‌های دارای ضبط')
                    ->falseLabel('فقط تماس‌های بدون ضبط')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('recording_file')->where('recording_file', '!=', ''),
                        false: fn (Builder $query) => $query->whereNull('recording_file')->orWhere('recording_file', ''),
                    ),

                Filter::make('created_at')
                    ->form([
                        DatePicker::make('from_date')->label('از تاریخ')->jalali(),
                        DatePicker::make('to_date')->label('تا تاریخ')->jalali(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from_date'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['to_date'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->actions([
                Action::make('download_recording')
                    ->label('دانلود فایل صوتی')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn (CallLog $record): bool => ! empty($record->recording_file) && Storage::disk((string) config('services.voip.recording_disk', 'local'))->exists($record->recording_file))
                    ->url(fn (CallLog $record): string => route('voip.recordings.stream', ['callLog' => $record->id]) . '?download=1')
                    ->openUrlInNewTab(),

                Action::make('create_order')
                    ->label('ثبت سفارش')
                    ->icon('heroicon-o-shopping-bag')
                    ->color('success')
                    ->url(function (CallLog $record): string {
                        if ($record->customer_id) {
                            return OrderResource::getUrl('create', ['customer_id' => $record->customer_id]);
                        }
                        return CustomerResource::getUrl('create', ['phone' => $record->caller_id]);
                    }),
            ]);
    }
}
