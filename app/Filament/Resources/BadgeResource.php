<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\BadgeResource\Pages;
use App\Models\Badge;
use Filament\Forms;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class BadgeResource extends Resource
{
    protected static ?string $model = Badge::class;

    protected static ?string $navigationGroup = 'Management';
    protected static ?string $navigationLabel = 'نشان‌های مشتریان';
    protected static ?string $modelLabel = 'نشان';
    protected static ?string $pluralModelLabel = 'نشان‌های مشتریان';
    protected static ?string $navigationIcon = 'heroicon-o-tag';
    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('مشخصات نشان')
                    ->description('عنوان، رنگ و آیکون شناسه بصری مشتری را تنظیم کنید.')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('name')
                                ->label('عنوان نشان')
                                ->placeholder('مثال: مشتری VIP، بدحساب، حساس به زمان...')
                                ->required()
                                ->maxLength(190)
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state ?? ''))),

                            TextInput::make('slug')
                                ->label('شناسه سیستمی (Slug)')
                                ->required()
                                ->unique(ignoreRecord: true)
                                ->maxLength(190),
                        ]),

                        Grid::make(2)->schema([
                            Select::make('color')
                                ->label('رنگ نشان')
                                ->options([
                                    'primary' => 'اصلی (کهربایی/طلایی)',
                                    'success' => 'سبز (خوش‌حساب / وفادار)',
                                    'danger'  => 'قرمز (بدحساب / پرخاشگر / مسدود)',
                                    'warning' => 'نارنجی (محتاط / نیازمند پیگیری)',
                                    'info'    => 'فیروزه‌ای (اطلاعاتی)',
                                    'gray'    => 'خاکستری (خنثی)',
                                ])
                                ->default('primary')
                                ->required()
                                ->native(false),

                            Select::make('icon')
                                ->label('آیکون نشان')
                                ->options([
                                    'heroicon-m-star'                 => '⭐ ستاره (VIP / ویژه)',
                                    'heroicon-m-check-badge'          => '🛡️ نشان تایید (خوش‌حساب)',
                                    'heroicon-m-exclamation-triangle' => '⚠️ مثلث هشدار (بدقلق / حساس)',
                                    'heroicon-m-no-symbol'            => '🚫 علامت ورود ممنوع (پرخاشگر)',
                                    'heroicon-m-banknotes'            => '💵 اسکناس (بدهکار / تسویه سخت)',
                                    'heroicon-m-clock'                => '⏰ ساعت (حساس به زمان تحویل)',
                                    'heroicon-m-heart'                => '❤️ قلب (مشتری وفادار)',
                                    'heroicon-m-chat-bubble-left-ellipsis' => '💬 پیام (توضیح‌دار)',
                                ])
                                ->searchable()
                                ->native(false),
                        ]),

                        Toggle::make('is_visible_to_driver')
                            ->label('قابل مشاهده برای راننده در اپلیکیشن')
                            ->helperText('در صورت فعال بودن، راننده این نشان را در کارت سفارش خود بر روی گوشی خواهد دید.')
                            ->default(true)
                            ->onColor('success')
                            ->offColor('danger'),

                        Textarea::make('description')
                            ->label('راهنمای درون‌سازمانی (توضیحات برای اپراتورها)')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('عنوان نشان')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('preview')
                    ->label('پیش‌نمایش بصری')
                    ->getStateUsing(fn (Badge $record): string => $record->name)
                    ->badge()
                    ->color(fn (Badge $record): string => $record->color)
                    ->icon(fn (Badge $record): ?string => $record->icon),

                TextColumn::make('slug')
                    ->label('شناسه سیستمی')
                    ->fontFamily('mono')
                    ->color('gray'),

                IconColumn::make('is_visible_to_driver')
                    ->label('رویت راننده')
                    ->boolean()
                    ->alignCenter(),

                TextColumn::make('customers_count')
                    ->label('تعداد مشتریان الصاقی')
                    ->counts('customers')
                    ->alignCenter()
                    ->badge()
                    ->color('gray'),

                TextColumn::make('created_at')
                    ->label('تاریخ ایجاد')
                    ->jalaliDateTime('Y/m/d')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_visible_to_driver')
                    ->label('فیلتر رویت راننده')
                    ->placeholder('همه نشان‌ها')
                    ->trueLabel('فقط نشان‌های قابل رویت راننده')
                    ->falseLabel('فقط نشان‌های محرمانه ادمین'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListBadges::route('/'),
            'create' => Pages\CreateBadge::route('/create'),
            'edit'   => Pages\EditBadge::route('/{record}/edit'),
        ];
    }
}
