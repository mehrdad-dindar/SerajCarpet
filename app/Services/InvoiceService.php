<?php

namespace App\Services;

use App\Enums\ItemDeliveryStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Exception;

class InvoiceService
{
    /**
     * Generate an invoice for the given order.
     *
     * @param Order $order
     * @return Invoice
     *
     * @throws Exception
     */
    public function generate(Order $order): array
    {
        return DB::transaction(function () use ($order) {
            $invoiceData = [
                'amount' => $order->total,
                'status' => 'pending',
                'expire_at' => Carbon::now()->addDays(7),
            ];

            if ($order->invoice()->exists()) {
                $order->invoice()->update($invoiceData);
                return [
                    'invoice' => $order->invoice()->first(),
                    'created' => false,
                ];
            }

            $invoice = $order->invoice()->create($invoiceData);

            return [
                'invoice' => $invoice,
                'created' => true,
            ];
        });
    }

    public function issueInvoice(Order $order): void
    {
        try {
            ['invoice' => $invoice, 'created' => $created] = $this->generate($order);

            Notification::make()
                ->title($created ? __('Invoice created') : __('Invoice updated'))
                ->body(__("Invoice ID: #:id - Amount: :amount", [
                    'id' => $invoice->id,
                    'amount' => number_format($invoice->amount),
                ]))
                ->success()
                ->send();
        } catch (\Exception $e) {
            Notification::make()
                ->title(__('Invoice creation failed'))
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * تعدیل هوشمند فاکتور برای تحویل کسری (Partial Delivery)
     *
     * @param Order $order
     * @param array<int> $deliveredItemIds لیست شناسه‌های اقلامی که در این مرحله تحویل مشتری می‌شوند
     * @return array{
     *     delivered_amount: int,
     *     deferred_amount: int,
     *     delivered_count: int,
     *     delayed_count: int,
     *     invoice: Invoice
     * }
     */
    public function adjustForPartialDelivery(Order $order, array $deliveredItemIds): array
    {
        return DB::transaction(function () use ($order, $deliveredItemIds) {
            $order->loadMissing(['items', 'invoice']);

            $deliveredSubTotal = 0;
            $delayedSubTotal = 0;
            $deliveredCount = 0;
            $delayedCount = 0;

            foreach ($order->items as $item) {
                if (in_array($item->id, $deliveredItemIds, true)) {
                    $item->update([
                        'delivery_status' => ItemDeliveryStatus::DELIVERED,
                    ]);
                    $deliveredSubTotal += (int) $item->sub_total;
                    $deliveredCount++;
                } else {
                    $item->update([
                        'delivery_status' => ItemDeliveryStatus::DELAYED_IN_FACTORY,
                    ]);
                    $delayedSubTotal += (int) $item->sub_total;
                    $delayedCount++;
                }
            }

            // اعمال تخفیف کل سفارش روی مبالغ تحویلی با رعایت سقف صفر
            $discount = (int) ($order->discount ?? 0);
            $payableDelivered = max(0, $deliveredSubTotal - $discount);

            // به‌روزرسانی مبلغ فاکتور به میزان اقلام تحویل داده شده در این مرحله
            $invoice = $order->invoice ?? $this->generate($order)['invoice'];

            $invoice->update([
                'amount' => (string) $payableDelivered,
            ]);

            return [
                'delivered_amount' => $payableDelivered,
                'deferred_amount'  => $delayedSubTotal,
                'delivered_count'  => $deliveredCount,
                'delayed_count'    => $delayedCount,
                'invoice'          => $invoice->fresh(),
            ];
        });
    }
}
