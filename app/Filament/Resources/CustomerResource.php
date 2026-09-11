<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Resources\CustomerResource\RelationManagers;
use App\Models\Badge;
use App\Models\Customer;
use Filament\Forms;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static ?string $navigationGroup = 'Management';
    protected static ?string $navigationLabel = 'مشتریان';
    protected static ?string $pluralModelLabel = 'مشتریان';
    protected static ?string $modelLabel = 'مشتری';
    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('اطلاعات هویتی و نشان‌ها')
                    ->schema([
                        Grid::make(3)->schema([
                            TextInput::make('name')
                                ->label(__('Customer Name'))
                                ->required()
                                ->maxLength(190),

                            TextInput::make('phone')
                                ->label(__('Customer Phone'))
                                ->tel()
                                ->unique(
                                    table: 'customers',
                                    column: 'phone',
                                    ignorable: fn (?Customer $record) => $record
                                )
                                ->required(),

                            TextInput::make('phone2')
                                ->label(__("Customer's second contact number"))
                                ->tel(),
                        ]),

                        Select::make('badges')
                            ->label('نشان‌ها و برچسب‌های مشتری')
                            ->relationship('badges', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->hint('الصاق نشان‌های رفتاری و مالی به پرونده مشتری جهت آگاهی اپراتورها و رانندگان')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('شناسه')
                    ->sortable()
                    ->fontFamily('mono'),

                TextColumn::make('name')
                    ->label('نام مشتری')
                    ->searchable()
                    ->weight('bold'),

                TextColumn::make('phone')
                    ->label('شماره تماس')
                    ->searchable()
                    ->fontFamily('mono')
                    ->copyable(),

                TextColumn::make('badges.name')
                    ->label('نشان‌ها')
                    ->badge()
                    ->color(function (string $state, Customer $record): string {
                        return $record->badges->firstWhere('name', $state)?->color ?? 'primary';
                    })
                    ->icon(function (string $state, Customer $record): ?string {
                        return $record->badges->firstWhere('name', $state)?->icon;
                    }),

                TextColumn::make('created_at')
                    ->label('تاریخ عضویت')
                    ->jalaliDateTime('Y/m/d')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('badges')
                    ->label('فیلتر بر اساس نشان')
                    ->relationship('badges', 'name')
                    ->preload()
                    ->multiple(),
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

    public static function getRelations(): array
    {
        return [
            RelationManagers\AdminCommentsRelationManager::class,
            RelationManagers\OrdersRelationManager::class,
            RelationGroup::make('پرداخت‌ها', [
                RelationManagers\InvoicesRelationManager::class,
                RelationManagers\TransactionsRelationManager::class,
            ])->icon('heroicon-o-banknotes'),
            RelationManagers\AddressRelationManager::class,
            RelationManagers\CallLogsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit'   => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
