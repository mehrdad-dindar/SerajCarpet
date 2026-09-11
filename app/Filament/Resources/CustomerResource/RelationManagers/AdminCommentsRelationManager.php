<?php

declare(strict_types=1);

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Models\Comment;
use App\Models\User;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class AdminCommentsRelationManager extends RelationManager
{
    protected static string $relationship = 'adminComments';

    protected static ?string $title = 'یادداشت‌ها و هشدارهای مدیریتی';
    protected static ?string $modelLabel = 'یادداشت مدیریتی';
    protected static ?string $pluralModelLabel = 'یادداشت‌های مدیریتی';
    protected static ?string $icon = 'heroicon-o-chat-bubble-bottom-center-text';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Textarea::make('body')
                    ->label('متن یادداشت / هشدار مدیریتی')
                    ->placeholder('نکات مهم رفتاری، سوابق بدحسابی، حساسیت‌ها یا نحوه برخورد با این مشتری را یادداشت کنید...')
                    ->required()
                    ->rows(4)
                    ->columnSpanFull(),

                Toggle::make('is_visible_to_driver')
                    ->label('نمایش به عنوان هشدار برای راننده در اپلیکیشن')
                    ->helperText('با فعال‌سازی این گزینه، این یادداشت در کارت ماموریت راننده به عنوان نکته ضروری نمایش داده می‌شود.')
                    ->default(false)
                    ->onColor('warning')
                    ->offColor('gray')
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('body')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('commenter.name')
                    ->label('ثبت‌کننده')
                    ->default('سیستم')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('body')
                    ->label('متن یادداشت')
                    ->wrap()
                    ->searchable(),

                IconColumn::make('is_visible_to_driver')
                    ->label('رویت راننده')
                    ->boolean()
                    ->alignCenter(),

                TextColumn::make('created_at')
                    ->label('زمان ثبت')
                    ->jalaliDateTime('Y/m/d - H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_visible_to_driver')
                    ->label('فیلتر رویت راننده')
                    ->trueLabel('فقط هشدارهای راننده')
                    ->falseLabel('فقط یادداشت‌های محرمانه دفتر'),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->label('افزودن یادداشت جدید')
                    ->mutateFormDataUsing(function (array $data): array {
                        $currentUser = Auth::user();
                        $data['commenter_type'] = $currentUser ? get_class($currentUser) : User::class;
                        $data['commenter_id'] = $currentUser?->id ?? 1;
                        return $data;
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->emptyStateHeading('هیچ یادداشت مدیریتی برای این مشتری ثبت نشده است.')
            ->emptyStateIcon('heroicon-o-chat-bubble-bottom-center-text');
    }
}
