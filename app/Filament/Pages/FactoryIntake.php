<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Models\Driver;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FactoryIntake extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $navigationGroup = 'Management';
    protected static ?string $navigationLabel = 'بارانداز کارخانه (تحویل بار)';
    protected static ?string $title = 'ایستگاه بارانداز و تحویل‌گیری فرش از راننده';
    protected static ?int $navigationSort = 3;

    protected static string $view = 'filament.pages.factory-intake';

    // شناسه راننده انتخابی (اختیاری؛ با اسکن تگ نیز خودکار شناسایی می‌شود)
    public ?int $selectedDriverId = null;

    // بارکد ورودی متصدی
    public string $barcodeInput = '';

    // آمار زنده تخلیه بار راننده
    public int $totalCarpetsInVan = 0;
    public int $unloadedCarpetsCount = 0;
    public int $progressPercentage = 0;

    // آخرین قلم اسکن‌شده جهت نمایش بازخورد درشت روی مانیتور
    public ?array $lastScannedItem = null;

    // لیست آخرین اقلام اسکن‌شده در این سشن (Feed زنده بارانداز)
    public array $recentScans = [];

    public function mount(): void
    {
        $this->refreshVanStatistics();
    }

    public function updatedSelectedDriverId(): void
    {
        $this->refreshVanStatistics();
    }

    public function refreshVanStatistics(): void
    {
        if (! $this->selectedDriverId) {
            $this->totalCarpetsInVan = 0;
            $this->unloadedCarpetsCount = 0;
            $this->progressPercentage = 0;
            return;
        }

        // واکشی فرش‌های جمع‌آوری شده توسط این راننده که در راه کارخانه بوده‌اند
        $receivedStatusId = OrderStatus::where('name', OrderStatusEnum::CARPETS_RECEIVED->value)->value('id');
        $inFactoryStatusId = OrderStatus::where('name', OrderStatusEnum::SENT_TO_FACTORY_FOR_WASHING->value)->value('id');

        $driverOrders = Order::query()
            ->where('driver_id', $this->selectedDriverId)
            ->whereIn('status_id', array_filter([$receivedStatusId, $inFactoryStatusId]))
            ->whereDate('collected_at', Carbon::today())
            ->pluck('id');

        $total = OrderItem::whereIn('order_id', $driverOrders)->count();
        $unloaded = OrderItem::whereIn('order_id', $driverOrders)
            ->whereHas('order', fn ($q) => $q->where('status_id', $inFactoryStatusId))
            ->count();

        $this->totalCarpetsInVan = $total;
        $this->unloadedCarpetsCount = $unloaded;
        $this->progressPercentage = $total > 0 ? (int) round(($unloaded / $total) * 100) : 0;
    }

    /**
     * پردازش بلادرنگ بارکد اسکن‌شده از طریق بارکدخوان یا دوربین
     */
    public function processBarcode(): void
    {
        $rawCode = trim($this->barcodeInput);
        $this->barcodeInput = ''; // پاکسازی فوری فیلد جهت اسکن قطاری بعدی

        if (blank($rawCode)) {
            return;
        }

        // ۱. جستجوی قلم کالا بر اساس تگ یکتا در ساختار JSON ستون options
        $orderItem = OrderItem::with(['order.customer', 'order.driver', 'property', 'color'])
            ->where('options->tag_code', $rawCode)
            ->orWhere('id', is_numeric($rawCode) ? (int) $rawCode : 0)
            ->first();

        // اگر بر اساس تگ پیدا نشد، فرمت سنتی ORDERID-INDEX را بررسی می‌کنیم
        if (! $orderItem && str_contains($rawCode, '-')) {
            [$orderId, $index] = explode('-', $rawCode);
            if (is_numeric($orderId)) {
                $orderItem = OrderItem::with(['order.customer', 'order.driver', 'property', 'color'])
                    ->where('order_id', (int) $orderId)
                    ->skip(max(0, ((int) $index) - 1))
                    ->first();
            }
        }

        // سناریو خطا: تگ نامعتبر
        if (! $orderItem || ! $orderItem->order) {
            $this->dispatch('play-error-sound');
            Notification::make()
                ->title('بارکد نامعتبر است')
                ->body("هیچ فرشی با شناسه یا تگ '{$rawCode}' در سیستم یافت نشد.")
                ->danger()
                ->send();
            return;
        }

        $order = $orderItem->order;

        // سناریو تکراری: فرش قبلاً وارد سالن شستشو شده است
        if ($order->sent_to_factory_at && $order->status?->name === OrderStatusEnum::SENT_TO_FACTORY_FOR_WASHING->value) {
            $this->dispatch('play-warning-sound');
            Notification::make()
                ->title('اسکن تکراری')
                ->body("فرش با تگ '{$rawCode}' قبلاً در ساعت " . verta($order->sent_to_factory_at)->format('H:i') . ' پذیرش شده است.')
                ->warning()
                ->send();
            return;
        }

        // ۲. شناسایی خودکار راننده از روی سفارش در صورت عدم انتخاب
        if (! $this->selectedDriverId && $order->driver_id) {
            $this->selectedDriverId = $order->driver_id;
        }

        // ۳. پردازش ورود فرش به کارخانه در دیتابیس
        DB::transaction(function () use ($order, $orderItem, $rawCode) {
            // ثبت وضعیت آیتم به ورود به کارخانه
            $orderItem->update([
                'options' => array_merge(is_array($orderItem->options) ? $orderItem->options : [], [
                    'scanned_at_factory' => now()->toIso8601String(),
                    'factory_operator_id' => auth()->id(),
                ]),
            ]);

            // بررسی اینکه آیا تمام فرش‌های این سفارش اسکن شده‌اند یا خیر
            $totalOrderItems = $order->items()->count();
            $scannedOrderItems = $order->items()
                ->whereNotNull('options->scanned_at_factory')
                ->count();

            $isOrderComplete = ($scannedOrderItems >= $totalOrderItems);

            if ($isOrderComplete) {
                $washingStatusId = OrderStatus::where('name', OrderStatusEnum::SENT_TO_FACTORY_FOR_WASHING->value)->value('id')
                    ?? $order->status_id;

                $order->update([
                    'status_id'           => $washingStatusId,
                    'sent_to_factory_at'  => Carbon::now(),
                ]);

                activity('order')
                    ->causedBy(auth()->user())
                    ->performedOn($order)
                    ->log("تخلیه کامل تمام فرش‌ها در بارانداز و ارتقای سفارش به سالن شستشو");
            }

            // ۴. آماده‌سازی فیدبک بصری آخرین اسکن
            $this->lastScannedItem = [
                'tag_code'      => $rawCode,
                'customer_name' => $order->customer?->name ?? 'مشتری ناشناس',
                'order_id'      => $order->id,
                'property_name' => $orderItem->property?->fullTitle ?? 'فرش',
                'color_name'    => $orderItem->color?->name ?? 'نامشخص',
                'dimensions'    => $orderItem->dimensions,
                'driver_name'   => $order->driver?->name ?? 'بدون راننده',
                'is_completed'  => $isOrderComplete,
                'scanned_time'  => now()->format('H:i:s'),
            ];

            array_unshift($this->recentScans, $this->lastScannedItem);
            $this->recentScans = array_slice($this->recentScans, 0, 15);
        });

        // ۵. پخش صدای موفقیت و به‌روزرسانی آمار وانت
        $this->dispatch('play-success-sound');
        $this->refreshVanStatistics();

        if ($this->lastScannedItem['is_completed']) {
            Notification::make()
                ->title("تخلیه کامل سفارش #{$order->id}")
                ->body("کلیه اقلام سفارش {$order->customer?->name} با موفقیت به سالن شستشو منتقل شد.")
                ->success()
                ->send();
        }
    }
}
