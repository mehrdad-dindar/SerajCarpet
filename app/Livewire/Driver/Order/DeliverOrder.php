<?php

declare(strict_types=1);

namespace App\Livewire\Driver\Order;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Enums\SmsPattern;
use App\Events\OrderLogCreated;
use App\Jobs\SendSmsJob;
use App\Models\Invoice;
use App\Models\OptimizedRoute;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Transaction;
use App\Services\InvoiceService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Spatie\Activitylog\Models\Activity;

#[Title('تحویل فرش و تسویه حساب')]
#[Layout('driver.layouts.app')]
class DeliverOrder extends Component
{
    use LivewireAlert;
    use WithFileUploads;

    public Order $order;
    public ?Invoice $invoice = null;

    // ۱. چک‌لیست اقلام تطبیق‌داده‌شده
    public array $verifiedItemIds = [];

    // ۲. روش تسویه حساب: 'pos' | 'online_qr' | 'online_sms' | 'cash'
    public string $paymentMethod = 'pos';

    // فیلدهای کارتخوان سیار
    public string $posRrn = '';
    public string $posBankName = 'ملی / سداد';
    public $posReceiptPhoto;

    // مدیریت عدم حضور مشتری / مراجعه مجدد
    public bool $showRevisitModal = false;
    public string $revisitReason = 'not_home';
    public string $revisitNotes = '';

    public int $totalPayableAmount = 0;
    public int $previouslyPaidAmount = 0;
    public int $remainingPayable = 0;

    // ۱. فیلدهای امضا و تفکیک وضعیت هر تخته
    public ?string $customerSignatureBase64 = null;
    public array $itemDeliveryDecisions = []; // آرایه‌ای از ['itemId' => 'delivered' | 'delayed']

    public function mount(Order $order): void
    {
        $this->order = $order->loadMissing([
            'customer.driverVisibleBadges',
            'customer.driverVisibleComments',
            'address',
            'items.property',
            'items.color',
            'invoice'
        ]);

        // اگر فاکتور هنوز صادر نشده، آن را صادر می‌کنیم
        if (! $this->order->invoice) {
            app(InvoiceService::class)->generate($this->order);
            $this->order->refresh();
        }

        $this->invoice = $this->order->invoice;

        // پیش‌فرض: تمام اقلام تحویل داده می‌شوند
        foreach ($this->order->items as $item) {
            $this->itemDeliveryDecisions[$item->id] = 'delivered';
        }

        $this->recalculatePayableForCurrentSelection();
    }

    /**
     * بررسی دوره‌ای پرداخت آنلاین فاکتور با Livewire Polling
     */
    public function checkInvoicePaymentStatus(): void
    {
        if (! $this->invoice) {
            return;
        }

        $this->invoice->refresh();

        if ($this->invoice->status === 'paid') {
            $this->alert('success', 'پرداخت اینترنتی توسط مشتری با موفقیت تایید شد.');
        }
    }

    public function toggleItemVerification(int $itemId): void
    {
        if (in_array($itemId, $this->verifiedItemIds, true)) {
            $this->verifiedItemIds = array_values(array_diff($this->verifiedItemIds, [$itemId]));
        } else {
            $this->verifiedItemIds[] = $itemId;
        }
    }

    public function selectAllItems(): void
    {
        $this->verifiedItemIds = $this->order->items->pluck('id')->toArray();
    }

    /**
     * ارسال مجدد پیامک حاوی لینک درگاه پرداخت به موبایل مشتری
     */
    public function sendPaymentLinkSms(): void
    {
        if (! $this->order->customer?->phone || ! $this->invoice) {
            $this->alert('error', 'اطلاعات شماره مشتری یا فاکتور ناقص است.');
            return;
        }

        $paymentUrl = route('customer.panel.invoice.show', ['invoice' => $this->invoice->id]);

        try {
            SendSmsJob::dispatch(
                $this->order->customer->phone,
                SmsPattern::LOGIN, // یا الگوی اختصاصی لینک فاکتور
                [
                    "لینک پرداخت سفارش #{$this->order->id}:\n" . $paymentUrl
                ]
            );

            $this->alert('success', 'پیامک لینک پرداخت برای مشتری ارسال شد. منتظر تایید پرداخت بمانید.');
        } catch (\Throwable $e) {
            Log::error('Payment link SMS error: ' . $e->getMessage());
            $this->alert('error', 'خطا در ارسال پیامک.');
        }
    }

    // ۳. تغییر وضعیت یک تخته بین «تحویل» و «کسری/مانده در کارخانه»
    public function setItemDecision(int $itemId, string $status): void
    {
        $this->itemDeliveryDecisions[$itemId] = $status;
        $this->recalculatePayableForCurrentSelection();
    }

    // ۴. محاسبه لحظه‌ای مبالغ قابل پرداخت و مانده
    public function recalculatePayableForCurrentSelection(): void
    {
        $deliveredSubTotal = 0;
        $delayedSubTotal = 0;

        foreach ($this->order->items as $item) {
            if (($this->itemDeliveryDecisions[$item->id] ?? 'delivered') === 'delivered') {
                $deliveredSubTotal += (int) $item->sub_total;
            } else {
                $delayedSubTotal += (int) $item->sub_total;
            }
        }

        $discount = (int) ($this->order->discount ?? 0);
        $this->totalPayableAmount = max(0, $deliveredSubTotal - $discount);

        $this->previouslyPaidAmount = (int) Transaction::where('invoice_id', $this->invoice?->id)
            ->where('status', Transaction::STATUS_SUCCESS)
            ->sum('paid');

        $this->remainingPayable = max(0, $this->totalPayableAmount - $this->previouslyPaidAmount);
    }

    /**
     * ثبت تسویه نهایی، تغییر وضعیت به delivered_and_paid و فعال‌سازی نظرسنجی
     */
    public function finalizeDelivery(): void
    {
        $deliveredIds = collect($this->itemDeliveryDecisions)
            ->filter(fn ($decision) => $decision === 'delivered')
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->toArray();

        if (empty($deliveredIds)) {
            $this->alert('warning', 'حداقل یک تخته فرش باید تحویل مشتری شود؛ در غیر این صورت گزینه «مراجعه مجدد» را انتخاب کنید.');
            return;
        }

        // اعتبارسنجی کارتخوان در صورت پرداخت با پوز
        if ($this->paymentMethod === 'pos') {
            $this->validate([
                'posRrn' => 'required|string|min:4|max:30',
            ], ['posRrn.required' => 'شماره پیگیری کارتخوان الزامی است.']);
        }

        DB::transaction(function () use ($deliveredIds) {
            $isPartial = count($deliveredIds) < $this->order->items->count();

            // الف) تعدیل فاکتور از طریق متد اختصاصی InvoiceService
            $adjustment = app(InvoiceService::class)->adjustForPartialDelivery($this->order, $deliveredIds);

            // ب) ثبت تراکنش کارتخوان یا نقدی برای مبالغ اقلام تحویلی
            if ($this->remainingPayable > 0 && in_array($this->paymentMethod, ['pos', 'cash'], true)) {
                $paymentId = md5(uniqid('driver_', true));

                Transaction::create([
                    'payment_id'         => $paymentId,
                    'customer_id'        => $this->order->customer_id,
                    'invoice_id'         => $this->invoice->id,
                    'paid'               => $this->remainingPayable,
                    'status'             => Transaction::STATUS_SUCCESS,
                    'transaction_id'     => $this->paymentMethod === 'pos' ? $this->posRrn : 'CASH-' . time(),
                    'transaction_result' => [
                        'method'      => $this->paymentMethod,
                        'bank'        => $this->posBankName,
                        'driver_id'   => auth('driver')->id(),
                        'driver_name' => auth('driver')->user()?->name,
                        'date'        => now()->toDateTimeString(),
                        'is_partial'  => $isPartial,
                    ],
                ]);

                $this->invoice->update(['status' => 'paid']);
            }

            // ج) ذخیره امضای تحویل مشتری با متادیتای حقوقی
            if ($this->customerSignatureBase64) {
                $this->order->addMediaFromBase64($this->customerSignatureBase64)
                    ->usingFileName("signature_delivery_{$this->order->id}.png")
                    ->withCustomProperties([
                        'ip'         => request()->ip(),
                        'signed_at'  => now()->toIso8601String(),
                        'disclaimer' => 'اینجانب اقلام شسته‌شده فوق را به صورت صحیح و سالم تحویل گرفتم.',
                        'is_partial' => $isPartial,
                    ])
                    ->toMediaCollection('delivery_signature');
            }

            // د) وضعیت سفارش: در صورت کسری -> PARTIALLY_DELIVERED، در صورت کامل -> DELIVERED_AND_PAID
            $targetStatusName = $isPartial
                ? OrderStatusEnum::PARTIALLY_DELIVERED->value
                : OrderStatusEnum::DELIVERED_AND_PAID->value;

            $statusId = OrderStatus::where('name', $targetStatusName)->value('id') ?? OrderStatus::first()->id;

            $this->order->update(['status_id' => $statusId]);

            // ه) ثبت لاگ شفاف با جزئیات اقلام تحویلی و مانده
            activity('order')
                ->causedBy(auth('driver')->user())
                ->performedOn($this->order)
                ->withProperties([
                    'payment_method'  => $this->paymentMethod,
                    'delivered_count' => count($deliveredIds),
                    'delayed_count'   => $adjustment['delayed_count'],
                    'paid_amount'     => $this->remainingPayable,
                    'deferred_amount' => $adjustment['deferred_amount'],
                    'items_count'    => count($this->verifiedItemIds),
                ])
                ->log($isPartial ? 'تحویل ناقص سفارش با ثبت کسری در کارخانه' : 'تحویل و تسویه کامل کلیه اقلام سفارش');

            // ۴. انتشار رویداد جهت ارسال خودکار نظرسنجی رضایت‌پرسلاین
            $latestActivity = Activity::forSubject($this->order)->latest()->first();
            if ($latestActivity) {
                event(new OrderLogCreated($latestActivity, true));
            }
        });

        $this->alert('success', 'رسید تحویل ثبت شد.');
        $this->redirect(route('driver.orders'));
    }

    /**
     * ثبت سناریوی مراجعه مجدد / عدم حضور مشتری
     */
    public function submitRevisit(): void
    {
        $this->validate([
            'revisitReason' => 'required|string',
            'revisitNotes'  => 'nullable|string|max:500',
        ]);

        $revisitReasonsMap = [
            'not_home'              => 'عدم حضور مشتری در محل در زمان مراجعه',
            'postponed_by_customer' => 'درخواست موکول به زمان دیگر توسط مشتری',
            'money_issue'           => 'عدم آمادگی وجه تسویه توسط مشتری',
            'other'                 => 'سایر دلایل',
        ];

        $reasonText = $revisitReasonsMap[$this->revisitReason] ?? 'مراجعه مجدد';
        if (filled($this->revisitNotes)) {
            $reasonText .= " - یادداشت راننده: {$this->revisitNotes}";
        }

        DB::transaction(function () use ($reasonText) {
            $revisitStatusId = OrderStatus::where('name', OrderStatusEnum::REVISITING_DRIVER->value)->value('id');

            // انتقال تاریخ به ۲۴ ساعت بعد
            $newScheduleTime = Carbon::now()->addDay();

            $this->order->update([
                'status_id'         => $revisitStatusId,
                'time_apply_status' => $newScheduleTime,
            ]);

            $this->order->comments()->create([
                'body'           => "ثبت مراجعه مجدد توسط راننده: {$reasonText}",
                'commenter_type' => get_class(auth('driver')->user()),
                'commenter_id'   => auth('driver')->id(),
            ]);

            // بازنویسی مسیر بهینه شیفت
            app(OptimizedRoute::class)->calculateRoute([auth('driver')->id()]);
        });

        $this->showRevisitModal = false;

        $this->alert('info', 'سفارش در وضعیت مراجعه مجدد قرار گرفت و از لیست شیفت جاری خارج شد.', [
            'position' => 'center',
            'timer' => 3000,
        ]);

        $this->redirect(route('driver.orders'));
    }

    public function render(): View
    {
        return view('livewire.driver.order.deliver-order');
    }
}
