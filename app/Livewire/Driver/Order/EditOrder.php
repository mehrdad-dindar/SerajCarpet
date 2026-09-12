<?php

declare(strict_types=1);

namespace App\Livewire\Driver\Order;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Enums\SmsPattern;
use App\Events\OrderReceivedByDriver;
use App\Jobs\SendSmsJob;
use App\Models\CarpetColor;
use App\Models\Option;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\Property;
use App\Services\CarpetPricingService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('کارشناسی و تحویل فرش')]
#[Layout('driver.layouts.app')]
class EditOrder extends Component
{
    use LivewireAlert;
    use WithFileUploads;

    public Order $order;
    public int $currentStep = 1;

    // اقلام کارشناسی‌شده
    public array $inspectionItems = [];

    // خدمات جانبی کل سفارش و یادداشت‌ها
    public array $selectedGeneralOptions = [];
    public string $driverNotes = '';
    public ?string $audioNoteBase64 = null;

    // داده‌های پایه برای انتخاب‌ها
    public Collection $availableProperties;
    public Collection $availableColors;
    public Collection $availableOptions;
    public ?string $customerSignatureBase64 = null;

    // چک‌لیست عیوب رایج فرش
    public array $defectDefinitions = [
        'tear'       => 'پارگی یا سوراخ',
        'burn'       => 'سوختگی (اتو/ذغال)',
        'decay'      => 'پوسیدگی ریشه یا چله',
        'color_run'  => 'رنگ‌دویدگی / تداخل رنگ',
        'moth'       => 'بیدزدگی',
        'stain'      => 'لکه چربی یا جوهر شدید',
        'leather'    => 'شکستگی یا تاشدگی چرم',
    ];

    public function mount(Order $order): void
    {
        $this->order = $order->loadMissing([
            'customer.driverVisibleBadges',
            'customer.driverVisibleComments',
            'address',
            'items.property',
            'items.media'
        ]);

        $this->availableProperties = Property::with('serviceItem.service')->get();
        $this->availableColors = CarpetColor::all();
        $this->availableOptions = Option::all();

        $this->selectedGeneralOptions = Option::where('is_default', true)->pluck('id')->toArray();

        $this->initInspectionItems();
    }

    private function initInspectionItems(): void
    {
        if ($this->order->items->isNotEmpty()) {
            foreach ($this->order->items as $index => $item) {
                $options = is_array($item->options) ? $item->options : [];

                $this->inspectionItems[] = [
                    'id'                  => $item->id,
                    'tag_code'            => $options['tag_code'] ?? "{$this->order->id}-" . ($index + 1),
                    'property_id'         => $item->property_id,
                    'carpet_color_id'     => $item->carpet_color_id ?? $this->availableColors->first()?->id,
                    'dimensions'          => (float) $item->dimensions,
                    'quantity'            => (int) $item->quantity,
                    'unit_price'          => (int) $item->unit_price,
                    'sub_total'           => (int) $item->sub_total,
                    'is_custom_dimension' => false,
                    'length'              => '',
                    'width'               => '',
                    'defects'             => $options['defects'] ?? [],
                    'defect_pins'         => $options['defect_pins'] ?? [],
                    'temp_photos'         => [],
                    'existing_photos'     => $item->getMedia('carpet_images')->map(fn ($m) => $m->getUrl())->toArray(),
                ];
            }
        } else {
            $this->addEmptyItem();
        }
    }

    public function addEmptyItem(): void
    {
        $defaultProp = $this->availableProperties->first();
        $defaultColor = $this->availableColors->first();
        $itemIndex = count($this->inspectionItems) + 1;

        $this->inspectionItems[] = [
            'id'                  => null,
            'tag_code'            => "{$this->order->id}-{$itemIndex}",
            'property_id'         => $defaultProp?->id,
            'carpet_color_id'     => $defaultColor?->id,
            'dimensions'          => 12.0,
            'quantity'            => 1,
            'unit_price'          => (int) ($defaultProp?->price ?? 0),
            'sub_total'           => (int) (12.0 * ($defaultProp?->price ?? 0)),
            'is_custom_dimension' => false,
            'length'              => '',
            'width'               => '',
            'defects'             => [],
            'defect_pins'         => [],
            'temp_photos'         => [],
            'existing_photos'     => [],
        ];
    }

    public function removeItem(int $index): void
    {
        if (count($this->inspectionItems) <= 1) {
            $this->alert('warning', 'حداقل یک قلم کالا در سفارش الزامی است.');
            return;
        }

        unset($this->inspectionItems[$index]);
        $this->inspectionItems = array_values($this->inspectionItems);
    }

    public function applyPresetDimension(int $itemIndex, float $dimension): void
    {
        if (! isset($this->inspectionItems[$itemIndex])) {
            return;
        }

        $this->inspectionItems[$itemIndex]['dimensions'] = $dimension;
        $this->inspectionItems[$itemIndex]['is_custom_dimension'] = false;
        $this->recalculateItemSubTotal($itemIndex);
    }

    public function calculateCustomDimension(int $itemIndex): void
    {
        if (! isset($this->inspectionItems[$itemIndex])) {
            return;
        }

        $length = (float) ($this->inspectionItems[$itemIndex]['length'] ?? 0);
        $width = (float) ($this->inspectionItems[$itemIndex]['width'] ?? 0);

        if ($length > 0 && $width > 0) {
            $calculatedArea = round($length * $width, 2);
            $this->inspectionItems[$itemIndex]['dimensions'] = $calculatedArea;
            $this->recalculateItemSubTotal($itemIndex);
        }
    }

    public function updatedInspectionItems($value, string $key): void
    {
        // وقتی نوع خدمت، متراژ یا تعداد تغییر می‌کند
        if (str_contains($key, 'property_id') || str_contains($key, 'dimensions') || str_contains($key, 'quantity')) {
            $segments = explode('.', $key);
            $itemIndex = (int) $segments[0];

            if (isset($this->inspectionItems[$itemIndex])) {
                if (str_contains($key, 'property_id')) {
                    $prop = $this->availableProperties->firstWhere('id', $this->inspectionItems[$itemIndex]['property_id']);
                    $this->inspectionItems[$itemIndex]['unit_price'] = (int) ($prop?->price ?? 0);
                }
                $this->recalculateItemSubTotal($itemIndex);
            }
        }
    }

    public function recalculateItemSubTotal(int $itemIndex): void
    {
        $dims = (float) ($this->inspectionItems[$itemIndex]['dimensions'] ?? 1);
        $qty = (int) ($this->inspectionItems[$itemIndex]['quantity'] ?? 1);
        $price = (int) ($this->inspectionItems[$itemIndex]['unit_price'] ?? 0);

        $this->inspectionItems[$itemIndex]['sub_total'] = (int) round($dims * $qty * $price);
    }

    public function toggleDefect(int $itemIndex, string $defectKey): void
    {
        if (! isset($this->inspectionItems[$itemIndex])) {
            return;
        }

        $defects = $this->inspectionItems[$itemIndex]['defects'];

        if (in_array($defectKey, $defects, true)) {
            $defects = array_values(array_diff($defects, [$defectKey]));
        } else {
            $defects[] = $defectKey;
        }

        $this->inspectionItems[$itemIndex]['defects'] = $defects;
    }

    public function addDefectPin(int $itemIndex, float $x, float $y, string $label): void
    {
        if (! isset($this->inspectionItems[$itemIndex])) {
            return;
        }

        $this->inspectionItems[$itemIndex]['defect_pins'][] = [
            'x'     => round($x, 1),
            'y'     => round($y, 1),
            'label' => $label,
        ];
    }

    public function clearDefectPins(int $itemIndex): void
    {
        if (isset($this->inspectionItems[$itemIndex])) {
            $this->inspectionItems[$itemIndex]['defect_pins'] = [];
        }
    }

    public function getCalculatedTotalProperty(): int
    {
        return (int) collect($this->inspectionItems)->sum('sub_total');
    }

    public function submitInspection(): void
    {
        $this->validate([
            'inspectionItems'                   => 'required|array|min:1',
            'inspectionItems.*.property_id'     => 'required|exists:properties,id',
            'inspectionItems.*.dimensions'      => 'required|numeric|min:0.5',
            'inspectionItems.*.quantity'        => 'required|integer|min:1',
            'inspectionItems.*.tag_code'        => 'required|string|max:50',
            'inspectionItems.*.temp_photos.*'   => 'nullable|image|max:10240',
        ], [
            'inspectionItems.*.dimensions.min'    => 'حداقل متراژ باید ۰.۵ متر باشد.',
            'inspectionItems.*.tag_code.required' => 'شناسه تگ فرش الزامی است.',
        ]);

        $totalAmount = $this->calculatedTotal;

        DB::transaction(function () use ($totalAmount) {
            $receivedStatusId = OrderStatus::where('name', OrderStatusEnum::CARPETS_RECEIVED->value)->value('id');

            // ۱. به‌روزرسانی مشخصات اصلی سفارش (بدون ستون ناموجود options)
            $this->order->update([
                'status_id'    => $receivedStatusId,
                'total'        => $totalAmount,
                'sub_total'    => $totalAmount,
                'collected_at' => Carbon::now(),
            ]);

            // ۲. ثبت یا به‌روزرسانی اقلام کارشناسی‌شده و الصاق خدمات جانبی به آیتم‌ها
            $existingItemIds = $this->order->items()->pluck('id')->toArray();
            $processedItemIds = [];

            foreach ($this->inspectionItems as $itemData) {
                $optionsPayload = [
                    'tag_code'    => $itemData['tag_code'],
                    'defects'     => $itemData['defects'],
                    'defect_pins' => $itemData['defect_pins'],
                    'services'    => array_values(array_map('intval', $this->selectedGeneralOptions)),
                ];

                /** @var OrderItem $orderItem */
                $orderItem = OrderItem::updateOrCreate(
                    [
                        'id'       => $itemData['id'],
                        'order_id' => $this->order->id,
                    ],
                    [
                        'property_id'     => $itemData['property_id'],
                        'carpet_color_id' => $itemData['carpet_color_id'],
                        'dimensions'      => $itemData['dimensions'],
                        'quantity'        => $itemData['quantity'],
                        'unit_price'      => (string) $itemData['unit_price'],
                        'sub_total'       => (string) $itemData['sub_total'],
                        'options'         => $optionsPayload,
                        'is_custom'       => 0,
                    ]
                );

                $processedItemIds[] = $orderItem->id;

                // ذخیره عکس‌های گرفته‌شده از عیوب در مدیا لایبرری
                if (! empty($itemData['temp_photos'])) {
                    foreach ($itemData['temp_photos'] as $photo) {
                        $orderItem->addMedia($photo->getRealPath())
                            ->usingFileName('defect_' . time() . '_' . $photo->getClientOriginalName())
                            ->toMediaCollection('carpet_images');
                    }
                }
            }

            if ($this->customerSignatureBase64) {
                $this->order->addMediaFromBase64($this->customerSignatureBase64)
                    ->usingFileName("signature_intake_{$this->order->id}.png")
                    ->withCustomProperties([
                        'ip'         => request()->ip(),
                        'signed_at'  => now()->toIso8601String(),
                        'disclaimer' => 'اینجانب صحت عیوب ثبت‌شده و تعداد اقلام را تایید می‌نمایم.',
                    ])
                    ->toMediaCollection('customer_signature');
            }

            // حذف اقلامی که احیاناً توسط راننده حذف شده‌اند
            $toDelete = array_diff($existingItemIds, $processedItemIds);
            if (! empty($toDelete)) {
                OrderItem::whereIn('id', $toDelete)->delete();
            }

            // ۳. ذخیره یادداشت راننده و فایل صوتی برای کارخانه
            if (filled($this->driverNotes) || filled($this->audioNoteBase64)) {
                $comment = $this->order->comments()->create([
                    'body'           => $this->driverNotes ?: 'توضیحات کارشناسی راننده در محل',
                    'commenter_type' => get_class(auth('driver')->user()),
                    'commenter_id'   => auth('driver')->id(),
                ]);

                if ($this->audioNoteBase64 && preg_match('/^data:audio\/(\w+);base64,/', $this->audioNoteBase64, $matches)) {
                    $ext = $matches[1] === 'x-wav' ? 'wav' : $matches[1];
                    $data = base64_decode(substr($this->audioNoteBase64, strpos($this->audioNoteBase64, ',') + 1));
                    $tmpStream = fopen('php://temp', 'r+');
                    fwrite($tmpStream, $data);
                    rewind($tmpStream);

                    $comment->addMediaFromStream($tmpStream)
                        ->usingFileName('driver_voice_' . time() . '.' . $ext)
                        ->toMediaCollection('voice_notes');

                    fclose($tmpStream);
                }
            }

            // ۴. ارسال رویداد و پیامک تایید دریافت به مشتری
            event(new OrderReceivedByDriver($this->order));

            if ($this->order->customer?->phone) {
                try {
                    SendSmsJob::dispatch(
                        $this->order->customer->phone,
                        SmsPattern::ORDER_RECEIVED,
                        [
                            $this->order->customer->name ?? 'مشتری گرامی',
                            (string) $this->order->id,
                            verta($this->order->collected_at)->format('Y/m/d H:i'),
                            number_format($totalAmount),
                        ]
                    );
                } catch (\Throwable $e) {
                    Log::warning('SMS Sending Failed: ' . $e->getMessage());
                }
            }
        });

        $this->alert('success', "سفارش #{$this->order->id} با موفقیت تحویل گرفته و رسید صادر شد.", [
            'position' => 'center',
            'timer' => 3500,
        ]);

        $this->redirect(route('driver.orders'));
    }

    public function render(): View
    {
        return view('livewire.driver.order.edit-order');
    }

    /**
     * همگام‌سازی بسته کارشناسی ذخیره‌شده در IndexedDB هنگام قطعی اینترنت
     */
    #[On('sync-offline-order')]
    public function syncOfflineOrder(array $payload): void
    {
        $orderId = (int) ($payload['order_id'] ?? 0);

        if ($orderId !== $this->order->id) {
            return;
        }

        if (! empty($payload['items'])) {
            $this->inspectionItems = $payload['items'];
        }

        if (! empty($payload['driver_notes'])) {
            $this->driverNotes = (string) $payload['driver_notes'];
        }

        if (! empty($payload['audio_note'])) {
            $this->audioNoteBase64 = (string) $payload['audio_note'];
        }

        $this->submitInspection();
    }
}
