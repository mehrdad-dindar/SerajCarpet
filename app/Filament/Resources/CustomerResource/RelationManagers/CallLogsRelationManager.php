<?php

declare(strict_types=1);

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Resources\OrderResource;
use App\Models\CallLog;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class CallLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'callLogs';

    protected static ?string $title = 'تاریخچه تماس‌های مشتری';
    protected static ?string $modelLabel = 'تماس';
    protected static ?string $pluralModelLabel = 'تماس‌ها';
    protected static ?string $icon = 'heroicon-o-phone';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('caller_id')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('type')
                    ->label('نوع تماس')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'inbound'  => 'ورودی',
                        'outbound' => 'خروجی',
                        'missed'   => 'بی‌پاسخ',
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

                TextColumn::make('caller_id')
                    ->label('شماره تماس')
                    ->fontFamily('mono')
                    ->copyable()
                    ->weight('bold'),

                TextColumn::make('extension')
                    ->label('داخلی')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),

                TextColumn::make('duration')
                    ->label('مدت (ثانیه)')
                    ->formatStateUsing(fn ($state): string => (int) $state > 0 ? gmdate('i:s', (int) $state) : '---')
                    ->fontFamily('mono')
                    ->alignCenter(),

                TextColumn::make('created_at')
                    ->label('زمان تماس')
                    ->jalaliDateTime('Y/m/d - H:i:s')
                    ->sortable(),

                TextColumn::make('recording_file')
                    ->label('فایل مکالمه')
                    ->alignCenter()
                    ->formatStateUsing(function (?string $state, CallLog $record): HtmlString {
                        if (blank($state) || ! Storage::disk((string) config('services.voip.recording_disk', 'local'))->exists($state)) {
                            return new HtmlString('<span class="text-xs text-gray-400">فاقد ضبط</span>');
                        }

                        $streamUrl = route('voip.recordings.stream', ['callLog' => $record->id]);

                        return new HtmlString(<<<HTML
                            <audio controls preload="none" class="h-8 w-40 rounded-lg shadow-sm">
                                <source src="{$streamUrl}">
                            </audio>
                        HTML);
                    }),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('نوع تماس')
                    ->options([
                        'inbound'  => 'ورودی',
                        'outbound' => 'خروجی',
                        'missed'   => 'از دست رفته',
                    ]),
            ])
            ->headerActions([
                // تماس‌ها صرفاً توسط وب‌هوک PBX ثبت می‌شوند؛ بنابراین دکمه Create غیرفعال است.
            ])
            ->actions([
                Action::make('create_order')
                    ->label('ثبت سفارش جدید')
                    ->icon('heroicon-o-plus-circle')
                    ->color('success')
                    ->url(fn (): string => OrderResource::getUrl('create', [
                        'customer_id' => $this->getOwnerRecord()->id,
                    ])),

                Action::make('download')
                    ->label('دانلود صوت')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn (CallLog $record): bool => ! empty($record->recording_file) && Storage::disk((string) config('services.voip.recording_disk', 'local'))->exists($record->recording_file))
                    ->url(fn (CallLog $record): string => route('voip.recordings.stream', ['callLog' => $record->id]) . '?download=1')
                    ->openUrlInNewTab(),
            ])
            ->emptyStateHeading('هیچ سابقه تماسی برای این مشتری یافت نشد.')
            ->emptyStateIcon('heroicon-o-phone-x-mark');
    }
}
