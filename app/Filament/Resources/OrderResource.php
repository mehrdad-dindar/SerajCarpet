<?php

namespace App\Filament\Resources;

use App\Events\BulkOrderUpdated;
use App\Filament\Resources\CustomerResource\RelationManagers\AddressRelationManager;
use App\Filament\Resources\OrderResource\Pages;
use App\Filament\Resources\OrderResource\Widgets\OrderStatusHistoryWidget;
use App\Forms\Components\AddressForm;
use App\Models\Address;
use App\Models\CarpetColor;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Option;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Enums\OrderStatus as OrderStatusEnum;
use App\Models\Property;
use App\Services\InvoiceService;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Livewire;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\ActionSize;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Table;
use Hekmatinasser\Verta\Facades\Verta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Throwable;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?string $navigationGroup = 'Management';

    protected static ?string $navigationLabel = 'سفارش ها';

    protected static ?string $pluralModelLabel = 'سفارش ها';

    protected static ?string $modelLabel = 'سفارش';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                // ستون ۱: شناسه و وضعیت سفارش
                Tables\Columns\TextColumn::make('id')
                    ->label('سفارش')
                    ->prefix('#')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),

                // ستون ۲: وضعیت سفارش (یکتا و حذف ستون تکراری)
                Tables\Columns\TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->color(function (Order $record): string {
                        $enum = OrderStatusEnum::tryFrom($record->status?->name ?? '');
                        return $enum ? $enum->getColor() : ($record->status?->color ?? 'gray');
                    })
                    ->icon(function (Order $record): ?string {
                        return OrderStatusEnum::tryFrom($record->status?->name ?? '')?->getIcon();
                    })
                    ->formatStateUsing(fn (Order $record): string => $record->status?->label ?? 'نامشخص')
                    ->sortable(),

                // ستون ۳: مشخصات کامل مشتری (نام + تلفن + نشان‌ها در یک ستون منسجم)
                Tables\Columns\TextColumn::make('customer.name')
                    ->label('مشتری')
                    ->searchable(['name', 'phone', 'phone2'])
                    ->url(fn (Order $record): string => route('filament.admin.resources.customers.edit', $record->customer_id))
                    ->description(fn (Order $record): ?string => $record->customer?->phone)
                    ->weight('bold')
                    ->formatStateUsing(function (string $state, Order $record): string {
                        $badgeNames = $record->customer?->badges->pluck('name')->join('، ');
                        return $badgeNames ? "{$state} [{$badgeNames}]" : $state;
                    })
                    ->wrap(),

                // ستون ۴: آدرس و منطقه شهرداری
                Tables\Columns\TextColumn::make('area')
                    ->label('محدوده و آدرس')
                    ->badge()
                    ->color(fn ($state, Order $record): string => $record->address ? 'info' : 'danger')
                    ->getStateUsing(fn (Order $record): string => $record->address ? ('منطقه ' . ($record->address->municipality_zone ?? '-')) : 'فاقد آدرس')
                    ->description(fn (Order $record): string => $record->address ? $record->address->getFullAddress() : 'ثبت نشده', position: 'below')
                    ->wrap()
                    ->limit(55),

                // ستون ۵: نوبت شیفت و جمع‌آوری
                Tables\Columns\TextColumn::make('time_apply_status')
                    ->label('زمان‌بندی شیفت')
                    ->jalaliDateTime('d F - H:i')
                    ->description(function (Order $record): ?string {
                        if ($record->collected_at) {
//                            dd(Verta::parseFormat('d F Y - H:i','23 شهریور 1405 - 00:28'));
                            return 'تحویل وانت: ' . $record->collected_at;
                        }
                        return null;
                    })
                    ->fontFamily('mono')
                    ->sortable(),

                // ستون ۶: راننده (به جای SelectColumn سنگین، از TextColumn تعاملی استفاده شده است)
                Tables\Columns\TextColumn::make('driver.name')
                    ->label('راننده')
                    ->badge()
                    ->color(fn ($state): string => filled($state) ? 'success' : 'gray')
                    ->default('بدون راننده')
                    ->icon('heroicon-m-truck')
                    ->action(
                        Tables\Actions\Action::make('quickAssignDriver')
                            ->label('تغییر راننده')
                            ->modalHeading('تخصیص سریع راننده به سفارش')
                            ->form([
                                Select::make('driver_id')
                                    ->label('انتخاب راننده')
                                    ->options(Driver::where('status', 'active')->pluck('name', 'id'))
                                    ->required(),
                            ])
                            ->action(function (Order $record, array $data): void {
                                $record->update(['driver_id' => $data['driver_id']]);
                                Notification::make()->title('راننده سفارش بروزرسانی شد')->success()->send();
                            })
                    ),
            ])
            ->recordClasses(fn (Model $record): string => $record->in_person_delivery ? 'in_person_delivery' : '')
            ->filters([
                Tables\Filters\Filter::make('in_person_delivery')
                    ->query(fn (Builder $query): Builder => $query->where('in_person_delivery', true))
                    ->label(__('Delivery by customer')),
                Tables\Filters\SelectFilter::make('status')
                    ->relationship('status', 'label')
                    ->searchable()
                    ->preload()
                    ->translateLabel(),
                Tables\Filters\SelectFilter::make('driver')
                    ->relationship('driver', 'name')
                    ->searchable()
                    ->preload()
                    ->translateLabel(),
                Tables\Filters\SelectFilter::make('area')
                    ->multiple()
                    ->preload()
                    ->placeholder('مستثنی کردن مناطق')
                    ->options(function () {
                        return array_filter(Address::distinct()
                            ->orderBy('municipality_zone')
                            ->pluck('municipality_zone', 'municipality_zone')
                            ->toArray());
                    })
                    ->query(function ($query, $state) {
                        if (! $state['values']) {
                            return $query;
                        }

                        return $query->whereDoesntHave('address', function ($query) use ($state) {
                            $query->whereIn('municipality_zone', $state['values']);
                        });
                    })
                    ->translateLabel(),
                Tables\Filters\Filter::make('time_apply_status')
                    ->form([
                        Forms\Components\Fieldset::make('time_apply_status')
                            ->label(__('Reservation Date'))
                            ->schema([
                                DatePicker::make('reserved_from')
                                    ->label(__('from'))
                                    ->jalali(),
                                DatePicker::make('reserved_until')
                                    ->label(__('until'))
                                    ->jalali(),
                                Select::make('shift_time')
                                    ->label(__('Shift Hours'))
                                    ->columnSpanFull()
                                    ->options(fn (Get $get): array => ShiftSettings::getDayShifts(
                                        $get('reserved_from')
                                    ))
                                    ->visible(fn (Get $get) => $get('reserved_from') != null),
                            ]),

                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['reserved_from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('time_apply_status', '>=', $date)
                            )
                            ->when(
                                $data['reserved_until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('time_apply_status', '<=', $date)
                            )
                            ->when(
                                $data['shift_time'] ?? null,
                                fn (Builder $query, $time): Builder => $query->whereTime('time_apply_status', '=', $time)
                            );
                    }),
                Tables\Filters\Filter::make('collected_at')
                    ->form([
                        Forms\Components\Fieldset::make('collected_at')
                            ->label(__('Collection date'))
                            ->schema([
                                DatePicker::make('collected_from')
                                    ->label(__('from'))
                                    ->jalali(),
                                DatePicker::make('collected_until')
                                    ->label(__('until'))
                                    ->jalali(),
                            ]),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['collected_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('collected_at', '>=', $date),
                            )
                            ->when(
                                $data['collected_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('collected_at', '<=', $date),
                            );
                    }),
                Tables\Filters\Filter::make('sent_to_factory_at')
                    ->form([
                        Forms\Components\Fieldset::make('sent_to_factory_at')
                            ->label(__('Sent to Factory'))
                            ->schema([
                                DatePicker::make('sent_to_factory_from')
                                    ->label(__('from'))
                                    ->jalali(),
                                DatePicker::make('sent_to_factory_until')
                                    ->label(__('until'))
                                    ->jalali(),
                            ]),
                    ]),
                // TODO: sent_to_factory bayad takmil beshe;
                /*->query(function (Builder $query, array $data): Builder {
                    return $query
                        ->when(
                            $data['sent_to_factory_from'],
                            fn (Builder $query, $date): Builder => $query->whereDate('sent_to_factory_at', '>=', $date),
                        )
                        ->when(
                            $data['sent_to_factory_until'],
                            fn (Builder $query, $date): Builder => $query->whereDate('sent_to_factory_at', '<=', $date),
                        );
                }),*/
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('changeStatus')
                        ->label('Change status')
                        ->icon('heroicon-o-arrow-path-rounded-square')
                        ->translateLabel()
                        ->action(function ($record, array $data): void {
                            $reservationDate = $data['reservation_date'] ?? null;
                            $reservationTime = $data['reservation_time'] ?? null;
                            $time_apply_status = ($reservationDate && $reservationTime)
                                ? Carbon::parse("{$reservationDate} {$reservationTime}")
                                : null;

                            if ($reservationDate && $reservationTime) {
                                $time_apply_status = Carbon::parse("$reservationDate $reservationTime");
                            } else {
                                $time_apply_status = null;
                            }

                            $order = $record->update([
                                'status_id' => $data['status_id'],
                                'time_apply_status' => $time_apply_status ?? DB::raw('time_apply_status'),
                            ]);
                            if ($order) {
                                Notification::make()
                                    ->title('وضعیت سفارش‌ تغییر کرد')
                                    ->body('وضعیت سفارش #'.$record->id.' به ('. OrderStatus::getLabelById($data['status_id']) . ') تغییر داده شد!')
                                    ->success()
                                    ->send();
                            }
                        })
                        ->form([
                            Forms\Components\Select::make('status_id')
                                ->relationship('status', 'label')
                                ->hiddenLabel()
                                ->live()
                                ->required()
                                ->native(false)
                                ->label(__('Order Status')),
                            Forms\Components\Fieldset::make('reservation setting')
                                ->label(__('Reservation setting for'))
                                ->visible(
                                    fn (Get $get): bool => OrderStatus::where(
                                        'id',
                                            (int)$get('status_id')
                                    )->value('has_time') == true
                                )
                                ->schema([
                                    Forms\Components\DatePicker::make('reservation_date')
                                        ->prefixIcon('heroicon-o-calendar-days')
                                        ->label(__('Reservation Date'))
                                        ->translateLabel()
                                        ->reactive()
                                        ->default(Carbon::today()->toDateString())
                                        ->displayFormat('l - d F Y')
                                        ->required()
                                        ->jalali(),
                                    Select::make('reservation_time')
                                        ->visible(
                                            fn (Get $get): bool => ! is_null($get('reservation_date'))
                                        )
                                        ->label(__('Shift'))
                                        ->options(fn (Get $get): array => ShiftSettings::getDayShifts($get('reservation_date')))
                                        ->reactive()
                                        ->required(),
                                ]),
                        ]),
                    Tables\Actions\Action::make('assignDriver')
                        ->label('Assign Driver')
                        ->icon('heroicon-o-truck')
                        ->translateLabel()
                        ->action(function (Order $record, array $data): void {
                            $record->update([
                                'driver_id' => $data['driver_id'],
                            ]);
                        })
                        ->form([
                            Forms\Components\Select::make('driver_id')
                                ->label('Driver')
                                ->relationship('driver', 'name')
                                ->required(),
                        ]),
                    Tables\Actions\Action::make('issue-invoice')
                        ->label(fn ($record) => $record->invoice()->exists() ?
                            __('Reissuance of invoice') :
                            __('Issue Invoice'))
                        ->icon('heroicon-o-clipboard-document-list')
                        ->color('primary')
                        ->action(fn ($record) => app(invoiceService::class)->issueInvoice($record))
                        ->requiresConfirmation()
                        ->modalHeading(__('Are you sure you want to issue an invoice for this order?')),
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ])
                    ->button()
                    ->label('عملیات')
                    ->size(Tables\Enums\ActionsPosition::BeforeCells ? 'sm' : 'md'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('changeStatus')
                        ->label('Change status')
                        ->icon('heroicon-o-arrow-path-rounded-square')
                        ->translateLabel()
                        ->action(function (Collection $records, array $data): void {
                            $ids = $records->pluck('id');

                            $reservationDate = $data['reservation_date'] ?? null;
                            $reservationTime = $data['reservation_time'] ?? null;

                            if ($reservationDate && $reservationTime) {
                                $time_apply_status = Carbon::parse("$reservationDate $reservationTime");
                            } else {
                                $time_apply_status = null;
                            }

                            $orders = Order::whereIn('id', $ids)->update([
                                'status_id' => $data['status_id'],
                                'time_apply_status' => $time_apply_status ?? DB::raw('time_apply_status'),
                            ]);
                            if ($orders) {
                                event(new BulkOrderUpdated($records, $data['status_id']));
                                Notification::make()
                                    ->title('وضعیت سفارش‌های انتخابی تغییر کرد')
                                    ->body('وضعیت '.count($ids).' سفارش انتخاب شده به ('. OrderStatus::getLabelById($data['status_id']) . ') تغییر داده شد!')
                                    ->success()
                                    ->send();
                            }
                        })
                        ->form([
                            Forms\Components\Select::make('status_id')
                                ->relationship('status', 'label')
                                ->hiddenLabel()
                                ->live()
                                ->required()
                                ->native(false)
                                ->label(__('Order Status')),
                            Forms\Components\Fieldset::make('reservation setting')
                                ->label(__('Reservation setting for'))
                                ->visible(
                                    fn (Get $get): bool => OrderStatus::where(
                                        'id',
                                        intval($get('status_id'))
                                    )->value('has_time') == true
                                )
                                ->schema([
                                    Forms\Components\DatePicker::make('reservation_date')
                                        ->prefixIcon('heroicon-o-calendar-days')
                                        ->label(__('Reservation Date'))
                                        ->translateLabel()
                                        ->reactive()
                                        ->default(Carbon::today()->toDateString())
                                        ->displayFormat('l - d F Y')
                                        ->required()
                                        ->jalali(),
                                    Select::make('reservation_time')
                                        ->visible(
                                            fn (Get $get): bool => ! is_null($get('reservation_date'))
                                        )
                                        ->label(__('Shift'))
                                        ->options(fn (Get $get): array => ShiftSettings::getDayShifts($get('reservation_date')))
                                        ->reactive()
                                        ->required(),
                                ]),
                        ]),
                    Tables\Actions\BulkAction::make('assignDriver')
                        ->label('Assign Driver')
                        ->icon('heroicon-o-truck')
                        ->translateLabel()
                        ->action(function (Collection $records, array $data): void {
                            $ids = $records->pluck('id');
                            $orders = Order::whereIn('id', $ids)->update(['driver_id' => $data['driver_id']]);
                            if ($orders) {
                                event(new BulkOrderUpdated($records));
                            }
                        })
                        ->form([
                            Forms\Components\Select::make('driver_id')
                                ->label('Driver')
                                ->translateLabel()
                                ->relationship('driver', 'name')
                                ->required(),
                        ]),
                    Tables\Actions\BulkAction::make('issue-invoice')
                        ->label(__('Issue Invoice'))
                        ->icon('heroicon-o-clipboard-document-list')
                        ->color('primary')
                        ->action(function (Collection $records) {
                            $service = app(InvoiceService::class);

                            foreach ($records as $record) {
                                try {
                                    $service->issueInvoice($record);
                                } catch (Throwable $e) {
                                    Notification::make()
                                        ->title("خطا در فاکتور سفارش #{$record->id}")
                                        ->body($e->getMessage())
                                        ->danger()
                                        ->send();
                                }
                            }

                            Notification::make()
                                ->title(__('Invoice created'))
                                ->success()
                                ->send();
                        })
                        ->requiresConfirmation()
                        ->modalHeading(__('Are you sure you want to issue an invoice for this order?')),
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Grid::make('Order')
                    ->columnSpan(2)
                    ->schema([
                        Forms\Components\Section::make('اطلاعات مشتری')
                            ->schema([
                                Forms\Components\Select::make('customer_id')
                                    ->translateLabel()
                                    ->label('customer')
                                    ->prefixIcon('heroicon-o-user')
                                    ->relationship('customer', 'id_name')
                                    ->optionsLimit(10)
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('address_id', null))
                                    ->createOptionForm([
                                        Forms\Components\Grid::make()
                                            ->schema([
                                                Forms\Components\TextInput::make('name')
                                                    ->prefixIcon('heroicon-o-user')
                                                    ->label(__('Customer Name'))
                                                    ->required(),
                                                Forms\Components\TextInput::make('phone')
                                                    ->label(__('Customer Phone'))
                                                    ->prefixIcon('heroicon-o-phone')
                                                    ->unique()
                                                    ->required(),
                                                Forms\Components\TextInput::make('phone2')
                                                    ->prefixIcon('heroicon-o-phone')
                                                    ->label(__('Customer\'s second contact number')),
                                            ])
                                            ->columns(1),
                                    ])
                                    ->createOptionAction(fn ($action) => $action->modalWidth('sm'))
                                    ->required(),
                                Forms\Components\Placeholder::make('customer_profile_alerts')
                                    ->hiddenLabel()
                                    ->visible(fn (Get $get): bool => filled($get('customer_id')))
                                    ->columnSpanFull()
                                    ->content(function (Get $get): ?HtmlString {
                                        $customerId = $get('customer_id');
                                        if (! $customerId) {
                                            return null;
                                        }

                                        $customer = Customer::with(['badges', 'adminComments'])->find($customerId);
                                        if (! $customer || ($customer->badges->isEmpty() && $customer->adminComments->isEmpty())) {
                                            return null;
                                        }

                                        $badgesHtml = '';
                                        foreach ($customer->badges as $badge) {
                                            $colorClass = match ($badge->color) {
                                                'danger'  => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border-rose-300',
                                                'warning' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border-amber-300',
                                                'success' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border-emerald-300',
                                                'info'    => 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300 border-sky-300',
                                                default   => 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-300 border-slate-300',
                                            };
                                            $badgesHtml .= "<span class=\"inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {$colorClass}\">{$badge->name}</span> ";
                                        }

                                        $latestComment = $customer->adminComments->first();
                                        $warningHtml = '';
                                        if ($latestComment) {
                                            $driverTag = $latestComment->is_visible_to_driver ? '<span class="text-xs bg-amber-500 text-white px-1.5 py-0.5 rounded">قابل رویت راننده</span>' : '';
                                            $warningHtml = "
                                                <div class=\"mt-2 p-2.5 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 rounded-xl text-xs text-amber-900 dark:text-amber-200 leading-relaxed\">
                                                    <div class=\"flex items-center justify-between mb-1\">
                                                        <strong>⚠️ آخرین یادداشت مدیریتی:</strong>
                                                        {$driverTag}
                                                    </div>
                                                    <div>{$latestComment->body}</div>
                                                </div>
                                            ";
                                        }

                                        return new HtmlString("
                                            <div class=\"p-3 bg-slate-50 dark:bg-slate-800/50 rounded-2xl border border-slate-200 dark:border-slate-700\">
                                                <div class=\"text-xs font-bold text-slate-500 mb-1.5\">وضعیت و نشان‌های مشتری:</div>
                                                <div class=\"flex items-center gap-1.5 flex-wrap\">
                                                    {$badgesHtml}
                                                </div>
                                                {$warningHtml}
                                            </div>
                                        ");
                                    }),
                                Forms\Components\Select::make('address_id')
                                    ->prefixIcon('heroicon-o-map-pin')
                                    ->label(__("Customer's Address"))
                                    ->translateLabel()
                                    ->options(fn (Get $get) => Address::query()
                                        ->where('customer_id', $get('customer_id'))
                                        ->whereNotNull('address')
                                        ->pluck('address', 'id')
                                        ->sortKeysDesc())
                                    ->createOptionForm([
                                        Forms\Components\Grid::make('آدرس')
                                            ->schema([
                                                Tabs::make('Tabs')
                                                    ->tabs([
                                                        Tabs\Tab::make('Address Info')
                                                            ->icon('heroicon-o-map')
                                                            ->translateLabel()
                                                            ->schema(AddressForm::schema()),
                                                        Tabs\Tab::make('Description')
                                                            ->icon('heroicon-o-bookmark')
                                                            ->translateLabel()
                                                            ->schema([
                                                                Forms\Components\Textarea::make('description')
                                                                    ->rows(5)
                                                                    ->label(__('Address description')),
                                                            ]),
                                                    ]),
                                            ]),
                                    ])
                                    ->createOptionUsing(function (array $data, Get $get): int {
                                        $customer = Customer::findOrFail($get('customer_id'));
                                        $data['customer_id'] = $customer->id;
                                        $data = AddressForm::mutate($data);

                                        return $customer->addresses()->create($data)->getKey();
                                    })
                                    ->visible(fn (Get $get) => $get('customer_id'))
                                    ->searchable()
                                    ->preload(),
                            ])->columns()->icon('heroicon-o-user'),
                        Forms\Components\Section::make('موارد سفارش')
                            ->schema([
                                Forms\Components\Repeater::make('items')
                                    ->label(__('Items'))
                                    ->translateLabel()
                                    ->relationship()
                                    ->reorderable()
                                    ->defaultItems(1)
                                    ->hiddenLabel()
                                    ->schema([
                                        Forms\Components\Grid::make()
                                            ->schema([
                                                Forms\Components\Select::make('property_id')
                                                    ->label(__('Select Service'))
                                                    ->translateLabel()
                                                    ->required()
                                                    ->reactive()
                                                    ->helperText(fn (Get $get) => Property::find($get('property_id'))->helperText ?? '')
                                                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                        if (is_null($state)) {
                                                            return null;
                                                        }
                                                        $set('sub_total', ((int) $get('dimensions') ?? 1) * $get('quantity') * Property::find($state)->price);
                                                        $set('unit_price', Property::find($state)->price);
                                                    })
                                                    ->relationship('property', 'fullTitle')
                                                    ->getOptionLabelFromRecordUsing(function (Property $property) {
                                                        return $property->fullTitle;
                                                    })
                                                    ->searchable()
                                                    ->preload()
                                                    ->native(false)
                                                    ->columnSpan(3),
                                                Forms\Components\Select::make('dimensions')
                                                    ->options(function ($state, Get $get) {
                                                        if ($propertyId = $get('property_id')) {
                                                            $dimensions = Property::find($propertyId)->dimensions ?? [];

                                                            return array_combine($dimensions, $dimensions);
                                                        }

                                                        return [];
                                                    })
                                                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                        $set('sub_total', ((int) $get('dimensions') ?? 1) * $get('quantity') * Property::find($get('property_id'))->price);
                                                        $set('unit_price', Property::find($get('property_id'))->price);
                                                    })
                                                    ->translateLabel()
                                                    ->live()
                                                    ->hidden(function ($get, $set) {
                                                        $propertyId = $get('property_id');
                                                        $property = $propertyId ? Property::find($propertyId) : null;

                                                        if (! $propertyId || ! $property || ! $property->dimensions) {
                                                            $set('dimensions', 1);

                                                            return true;
                                                        }

                                                        return false;
                                                    })
                                                    ->columnSpan(2),
                                                Forms\Components\TextInput::make('quantity')
                                                    ->label(__('Quantity'))
                                                    ->translateLabel()
                                                    ->numeric()
                                                    ->default(1)
                                                    ->minValue(1)
                                                    ->reactive()
                                                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                        if ($get('property_id') !== null) {
                                                            $price = Property::find($get('property_id'))->price;
                                                            $set('sub_total', ((int) $get('dimensions') ?? 1) * $state * $price);
                                                            $set('unit_price', $price);
                                                        }
                                                    })
                                                    ->columnSpan(2)
                                                    ->required(),
                                                Forms\Components\Hidden::make('unit_price'),
                                                Forms\Components\TextInput::make('sub_total')
                                                    ->label(__('Sub Total Price'))
                                                    ->readOnly()
                                                    ->dehydrated()
                                                    ->translateLabel()
                                                    ->integer()
                                                    ->required()
                                                    ->columnSpan(4)
                                                    ->mask(RawJs::make('$money($input)'))
                                                    ->suffix('تومان')
                                                    ->stripCharacters('.')
                                                    ->mutateStateForValidationUsing(fn ($state) => str_replace(',', '', $state))
                                                    ->mutateDehydratedStateUsing(fn ($state) => str_replace(',', '', $state)),
                                                Forms\Components\Section::make(__('Additional Options'))
                                                    ->translateLabel()
                                                    ->collapsed()
                                                    ->icon('heroicon-o-squares-plus')
                                                    ->schema([
                                                        Forms\Components\Select::make('carpet_color_id')
                                                            ->label(__('Color'))
                                                            ->relationship('color', 'name')
                                                            ->searchable()
                                                            ->preload()
                                                            ->live()
                                                            ->translateLabel()
                                                            ->required(),
                                                        Forms\Components\Placeholder::make('color-hex')
                                                            ->visible(fn (Get $get) => filled($get('carpet_color_id')))
                                                            ->content(function (Get $get) {
                                                                $color = CarpetColor::find($get('carpet_color_id'));
                                                                return new HtmlString(
                                                                    '<div class="flex items-center gap-2" style="border: 2px solid '.$color->hex.';width:max-content;border-radius: 50px;"><span style="background-color: ' . $color->hex . ';color: white;display: inline-block;width: 32px;height: 32px;border-radius: 50px;border: 2px solid white;padding: 8px;"></span><span style="padding-left: 8px;">'.$color->name.'</span></div>'
                                                                );
                                                            })                                                                        ->label('رنگ انتخابی'),
                                                        Forms\Components\Select::make('options')
                                                            ->label('سایر خدمات')
                                                            ->multiple()
                                                            ->options(Option::pluck('name', 'id'))
                                                            ->default(Option::where('is_default', true)->pluck('id')->toArray())
                                                            ->mutateDehydratedStateUsing(fn (array $state) => array_map('intval', $state))
                                                            ->native(false)
                                                            ->required(),
                                                        Forms\Components\SpatieMediaLibraryFileUpload::make('Attachment')
                                                            ->multiple()
                                                            ->openable()
                                                            ->downloadable()
                                                            ->conversion('default')
                                                            ->translateLabel(),
                                                    ])
                                                    ->columns()
                                                    ->collapsible(),
                                            ])->columns(12),
                                    ])
                                    ->columns(1),
                                Forms\Components\Repeater::make('otherItems')
                                    ->label(__('Other Items'))
                                    ->translateLabel()
                                    ->relationship()
                                    ->defaultItems(0)
                                    ->hiddenLabel()
                                    ->columns(12)
                                    ->schema([
                                        Forms\Components\Hidden::make('is_custom')->default(1),
                                        Forms\Components\TextInput::make('title')
                                            ->columnSpan(4),
                                        Forms\Components\TextInput::make('quantity')
                                            ->label(__('Quantity'))
                                            ->translateLabel()
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1)
                                            ->reactive()
                                            ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                if ($price = str_replace(',', '', $get('unit_price'))) {
                                                    $set('sub_total', (int) $state * (int) $price);
                                                }
                                            })
                                            ->columnSpan(2)
                                            ->required(),
                                        Forms\Components\TextInput::make('unit_price')
                                            ->label(__('Unit Price'))
                                            ->columnSpan(3)
                                            ->mask(RawJs::make('$money($input)'))
                                            ->suffix('تومان')
                                            ->stripCharacters('.')
                                            ->reactive()
                                            ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                if ($price = str_replace(',', '', $state)) {
                                                    $set('sub_total', number_format((int) $get('quantity') * (int) $price));
                                                    $set('unit_price', number_format($price));
                                                }
                                            })
                                            ->mutateStateForValidationUsing(fn ($state) => str_replace(',', '', $state))
                                            ->mutateDehydratedStateUsing(fn ($state) => str_replace(',', '', $state)),
                                        Forms\Components\TextInput::make('sub_total')
                                            ->label(__('Sub Total Price'))
                                            ->readOnly()
                                            ->dehydrated()
                                            ->translateLabel()
                                            ->integer()
                                            ->required()
                                            ->columnSpan(3)
                                            ->mask(RawJs::make('$money($input)'))
                                            ->suffix('تومان')
                                            ->stripCharacters('.')
                                            ->mutateStateForValidationUsing(fn ($state) => str_replace(',', '', $state))
                                            ->mutateDehydratedStateUsing(fn ($state) => str_replace(',', '', $state)),
                                        Forms\Components\Section::make(__('Additional Options'))
                                            ->translateLabel()
                                            ->collapsed()
                                            ->icon('heroicon-o-squares-plus')
                                            ->schema([
                                                Forms\Components\Select::make('carpet_color_id')
                                                    ->label(__('Color'))
                                                    ->relationship('color', 'name')
                                                    ->searchable()
                                                    ->preload()
                                                    ->live()
                                                    ->translateLabel()
                                                    ->required(),
                                                Forms\Components\Placeholder::make('color-hex')
                                                    ->visible(fn (Get $get) => filled($get('carpet_color_id')))
                                                    ->content(function (Get $get) {
                                                        $color = CarpetColor::find($get('carpet_color_id'));
                                                        return new HtmlString(
                                                            '<div class="flex items-center gap-2" style="border: 2px solid '.$color->hex.';width:max-content;border-radius: 50px;"><span style="background-color: ' . $color->hex . ';color: white;display: inline-block;width: 32px;height: 32px;border-radius: 50px;border: 2px solid white;padding: 8px;"></span><span style="padding-left: 8px;">'.$color->name.'</span></div>'
                                                        );
                                                    })                                                                        ->label('رنگ انتخابی'),
                                                Forms\Components\Select::make('options')
                                                    ->label('سایر خدمات')
                                                    ->multiple()
                                                    ->options(Option::pluck('name', 'id'))
                                                    ->default(Option::where('is_default', true)->pluck('id')->toArray())
                                                    ->mutateDehydratedStateUsing(fn (array $state) => array_map('intval', $state))
                                                    ->native(false)
                                                    ->required(),
                                                Forms\Components\SpatieMediaLibraryFileUpload::make('Attachment')
                                                    ->multiple()
                                                    ->openable()
                                                    ->downloadable()
                                                    ->conversion('default')
                                                    ->translateLabel(),
                                            ])
                                            ->columns()
                                            ->collapsible(),
                                    ])
                                    ->columnSpanFull(),
                            ])->icon('heroicon-o-list-bullet'),
                    ]),
                Forms\Components\Grid::make('Order')
                    ->columnSpan(1)
                    ->schema([
                        Forms\Components\Section::make('توضیحات سفارش')
                            ->schema([
                                Forms\Components\Textarea::make('comment')
                                    ->hiddenLabel()
                                    ->placeholder('توضیحات سفارش را اینجا بنویسید')
                                    ->helperText('این توضیحات فقط برای همین سفارش ثبت میشود!')
                                    ->rows(5),
                                Livewire::make('order-comments')
                                    ->key('order-comments')
                                    ->visible(fn (?Order $record) => $record !== null),
                            ]),
                        Forms\Components\Section::make('وضعیت سفارش')
                            ->schema([
                                Forms\Components\Checkbox::make('in_person_delivery')
                                    ->live()
                                    ->afterStateUpdated(function (Set $set) {
                                        $set(
                                            'status_id',
                                            OrderStatus::whereName(OrderStatus::CARPETS_RECEIVED)->pluck('id')->first()
                                        );
                                    })
                                    ->reactive()
                                    ->dehydrated()
                                    ->label(__('Delivery by customer')),
                                Forms\Components\Select::make('status_id')
                                    ->relationship('status', 'label')
                                    ->default(OrderStatus::whereName(OrderStatus::IN_COLLECTIVE_LIST)->pluck('id')->first())
                                    ->hiddenLabel()
                                    ->reactive()
                                    ->required()
                                    ->label(__('Order Status')),
                                Forms\Components\Fieldset::make('reservation setting')
                                    ->label(__('Reservation setting for'))
                                    ->live()
                                    ->visible(
                                        fn (Get $get): bool => OrderStatus::where(
                                            'id',
                                            intval($get('status_id'))
                                        )->value('has_time') == true
                                    )
                                    ->schema([
                                        Forms\Components\DatePicker::make('reservation_date')
                                            ->prefixIcon('heroicon-o-calendar-days')
                                            ->label(__('Reservation Date'))
                                            ->reactive()
                                            ->default(verta())
                                            ->live()
                                            ->required()
                                            ->jalali(),
                                        Select::make('reservation_time')
                                            ->visible(
                                                fn (Get $get): bool => ! is_null($get('reservation_date'))
                                            )
                                            ->label(__('Shift'))
                                            ->options(fn (Get $get): array => ShiftSettings::getDayShifts(
                                                $get('reservation_date')
                                            ))
                                            ->reactive()
                                            ->required(),
                                    ]),

                            ]),
                        Forms\Components\Section::make('قیمت کل')
                            ->schema([
                                Forms\Components\Hidden::make('total')
                                    ->mutateDehydratedStateUsing(fn (Get $get) => self::calculateTotal($get)),
                                Forms\Components\Placeholder::make('order_total')
                                    ->label(__('Order Total'))
                                    ->reactive()
                                    ->content(
                                        fn (Get $get): ?string => number_format(
                                            self::calculateTotal($get)
                                        ).' تومان'
                                    ),
                            ]),
                    ]),
            ])->columns(3);
    }

    private static function calculateTotal($data): int
    {
        $items = array_merge($data('items'), $data('otherItems'));
        $total = 0;
        foreach ($items as $item) {
            $dimensions = 1;
            if (isset($item['dimensions'])) {
                $dimensions = (int) $item['dimensions'] ?? 1;
            }
            $quantity = (int) $item['quantity'] ?? 0;
            $unitPrice = (int) str_replace(',', '', $item['unit_price']);
            $total += $dimensions * $quantity * $unitPrice;
        }
        if ($total) {
            return $total;
        } else {
            return 1;
        }
    }

    public static function getRelations(): array
    {
        return [
            //            AddressRelationManager::class
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }

    public static function getWidgets(): array
    {
        return [
            OrderStatusHistoryWidget::class,
        ];
    }
}
