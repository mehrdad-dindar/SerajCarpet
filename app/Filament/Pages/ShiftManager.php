<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Widgets\ShiftOrdersChartWidget;
use App\Filament\Widgets\ShiftStatsOverviewWidget;
use App\Filament\Widgets\ShiftTransferLogsTableWidget;
use App\Jobs\MoveOrdersToNextShift;
use App\Models\OrderStatus;
use App\Models\SmsPattern;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\SettingsPage;
use Verta;

class ShiftManager extends SettingsPage
{
    protected static ?string $navigationLabel = 'مدیریت شیفت';
    protected static ?string $title = 'مدیریت شیفت‌ها و قوانین انتقال';
    protected static string $settings = ShiftSettings::class;
    protected static ?string $navigationGroup = 'System Setting';
    protected static ?int $navigationSort = 2;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('movePendingOrdersNow')
                ->label('انتقال دستی سفارشات معوقه')
                ->icon('heroicon-m-arrow-path-rounded-square')
                ->color('warning')
                ->modalHeading('انتقال فوری و دستی سفارشات معوقه')
                ->modalDescription('تمام سفارشاتی که تا این ساعت جمع‌آوری نشده‌اند، به شیفت بعدی منتقل خواهند شد.')
                ->modalSubmitActionLabel('اجرای انتقال')
                ->form([
                    TimePicker::make('end_of_shift')
                        ->label('انتقال سفارشات گذشته تا ساعت:')
                        ->default(fn (): string => Carbon::now('Asia/Tehran')->format('H:i'))
                        ->seconds(false)
                        ->required()
                        ->helperText('سفارشات تحویل‌نگرفته قبل از این ساعت مشمول جابجایی خواهند شد.'),
                ])
                ->action(function (array $data, ShiftSettings $settings): void {
                    $endOfShift = (string) ($data['end_of_shift'] ?? Carbon::now('Asia/Tehran')->format('H:i'));

                    $job = new MoveOrdersToNextShift($endOfShift, force: true);
                    $movedCount = $job->handle($settings);

                    if ($movedCount > 0) {
                        Notification::make()
                            ->title('انتقال سفارشات انجام شد')
                            ->body("تعداد {$movedCount} سفارش معوقه با موفقیت به شیفت بعدی منتقل شدند.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('سفارشی برای انتقال یافت نشد')
                            ->body('هیچ سفارش معوقه‌ای تا ساعت مشخص شده برای جابجایی وجود ندارد.')
                            ->info()
                            ->send();
                    }
                }),
        ];
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Tabs::make('ShiftSettingsTabs')
                    ->tabs([
                        Tab::make('تعریف شیفت‌های کاری')
                            ->icon('heroicon-o-calendar-days')
                            ->schema([
                                Forms\Components\Repeater::make('shifts')
                                    ->label('ساعت‌های کاری به تفکیک روز هفته')
                                    ->schema([
                                        Forms\Components\Select::make('day')
                                            ->label('روز هفته')
                                            ->options($this->getDaysOption())
                                            ->required(),
                                        Forms\Components\Grid::make()
                                            ->schema([
                                                Forms\Components\Fieldset::make('شیفت صبح')
                                                    ->columnSpan(1)
                                                    ->schema([
                                                        Forms\Components\Repeater::make('morning_shift_hours')
                                                            ->label('بازه زمانی')
                                                            ->columnSpanFull()
                                                            ->columns(2)
                                                            ->schema([
                                                                Forms\Components\TimePicker::make('morning_start')
                                                                    ->label('ساعت شروع')
                                                                    ->seconds(false)
                                                                    ->required(),
                                                                Forms\Components\TimePicker::make('morning_end')
                                                                    ->label('ساعت پایان')
                                                                    ->seconds(false)
                                                                    ->required(),
                                                            ]),
                                                    ]),
                                                Forms\Components\Fieldset::make('شیفت عصر')
                                                    ->columnSpan(1)
                                                    ->schema([
                                                        Forms\Components\Repeater::make('afternoon_shift_hours')
                                                            ->label('بازه زمانی')
                                                            ->columnSpanFull()
                                                            ->columns(2)
                                                            ->schema([
                                                                Forms\Components\TimePicker::make('afternoon_start')
                                                                    ->label('ساعت شروع')
                                                                    ->seconds(false)
                                                                    ->required(),
                                                                Forms\Components\TimePicker::make('afternoon_end')
                                                                    ->label('ساعت پایان')
                                                                    ->seconds(false)
                                                                    ->required(),
                                                            ]),
                                                    ]),
                                            ])
                                            ->columnSpanFull()
                                            ->columns(2),
                                    ])
                                    ->reorderable(false)
                                    ->columnSpanFull()
                                    ->addActionLabel('افزودن شیفت روز جدید'),
                            ]),

                        Tab::make('تنظیمات انتقال خودکار سفارشات')
                            ->icon('heroicon-o-arrow-path-rounded-square')
                            ->schema([
                                Forms\Components\Section::make('قوانین جابجایی سفارشات پایان شیفت')
                                    ->description('در صورتی که راننده سفارش‌های یک شیفت را جمع‌آوری نکرده باشد، سیستم آن‌ها را به صورت خودکار به شیفت بعدی منتقل می‌کند.')
                                    ->schema([
                                        Forms\Components\Toggle::make('auto_move_enabled')
                                            ->label('فعال‌سازی انتقال خودکار سفارشات باقی‌مانده')
                                            ->helperText('با فعال بودن این گزینه، در پایان هر شیفت، سفارشات معوقه به شیفت بعد منتقل می‌شوند.')
                                            ->onColor('success')
                                            ->offColor('danger')
                                            ->live(),

                                        Forms\Components\Select::make('movable_status_ids')
                                            ->label('وضعیت‌های مشمول انتقال')
                                            ->helperText('فقط سفارش‌هایی که در یکی از این وضعیت‌ها باشند به شیفت بعدی منتقل خواهند شد.')
                                            ->multiple()
                                            ->preload()
                                            ->options(fn () => OrderStatus::pluck('label', 'id')->toArray())
                                            ->visible(fn (Forms\Get $get) => $get('auto_move_enabled'))
                                            ->required(fn (Forms\Get $get) => $get('auto_move_enabled')),

                                        Forms\Components\TextInput::make('days_forward')
                                            ->label('انتقال به چند روز بعد (در صورت نبود شیفت در همان روز)')
                                            ->helperText('اگر شیفت دیگری در همان روز نباشد، سفارش به چند روز بعد منتقل شود؟ (پیش‌فرض: ۱ روز بعد)')
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1)
                                            ->maxValue(7)
                                            ->suffix('روز بعد')
                                            ->visible(fn (Forms\Get $get) => $get('auto_move_enabled'))
                                            ->required(fn (Forms\Get $get) => $get('auto_move_enabled')),

                                        Forms\Components\Textarea::make('move_log_comment')
                                            ->label('متن یادداشت در پرونده سفارش')
                                            ->helperText('این متن به عنوان دیدگاه سیستمی در تاریخچه سفارش ثبت می‌شود.')
                                            ->rows(2)
                                            ->visible(fn (Forms\Get $get) => $get('auto_move_enabled')),
                                    ])->columns(2),

                                Forms\Components\Section::make('اطلاع‌رسانی پیامکی انتقال شیفت')
                                    ->schema([
                                        Forms\Components\Toggle::make('send_sms_on_move')
                                            ->label('ارسال پیامک اطلاع‌رسانی به مشتری پس از انتقال')
                                            ->onColor('success')
                                            ->offColor('danger')
                                            ->live(),

                                        Forms\Components\Select::make('sms_pattern_code')
                                            ->label('انتخاب الگوی پیامک')
                                            ->options(fn () => SmsPattern::pluck('title', 'code')->toArray())
                                            ->searchable()
                                            ->visible(fn (Forms\Get $get) => $get('send_sms_on_move'))
                                            ->required(fn (Forms\Get $get) => $get('send_sms_on_move')),
                                    ])->columns(2)->visible(fn (Forms\Get $get) => $get('auto_move_enabled')),
                            ]),
                    ])
                    ->columnSpanFull()
                    ->persistTabInQueryString(),
            ]);
    }

    private function getDaysOption(): array
    {
        $now = Verta::now();
        $weekDays = [];

        for ($i = 0; $i <= 6; $i++) {
            $weekDays[$i] = $now->startWeek()->addDays($i)->format('l');
        }

        return $weekDays;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ShiftStatsOverviewWidget::class,
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            ShiftOrdersChartWidget::class,
            ShiftTransferLogsTableWidget::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int | array
    {
        return 3;
    }
}
