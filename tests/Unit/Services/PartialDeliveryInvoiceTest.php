<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\ItemDeliveryStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartialDeliveryInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected InvoiceService $invoiceService;
    protected Order $order;
    protected OrderItem $item1;
    protected OrderItem $item2;
    protected OrderItem $item3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->invoiceService = new InvoiceService();

        $status = OrderStatus::create([
            'name'  => 'in_distribution_list',
            'label' => 'در لیست توزیع',
            'color' => 'sky',
        ]);

        $customer = Customer::create(['name' => 'رضا عطاران', 'phone' => '09127770011']);

        $service = Service::create(['name' => 'شستشوی فرش']);
        $serviceItem = ServiceItem::create(['service_id' => $service->id, 'name' => 'ماشینی']);
        $property = Property::create([
            'service_item_id' => $serviceItem->id,
            'name'            => 'شستشوی ساده',
            'unit'            => 'meter',
            'price'           => 50000,
        ]);

        $this->order = Order::create([
            'customer_id' => $customer->id,
            'status_id'   => $status->id,
            'total'       => 1000000,
            'sub_total'   => 1000000,
        ]);

        // ایجاد ۳ تخته فرش
        $this->item1 = OrderItem::create([
            'order_id'        => $this->order->id,
            'property_id'     => $property->id,
            'dimensions'      => 6,
            'quantity'        => 1,
            'unit_price'      => 50000,
            'sub_total'       => 300000,
            'delivery_status' => ItemDeliveryStatus::READY_FOR_DELIVERY,
        ]);

        $this->item2 = OrderItem::create([
            'order_id'        => $this->order->id,
            'property_id'     => $property->id,
            'dimensions'      => 6,
            'quantity'        => 1,
            'unit_price'      => 50000,
            'sub_total'       => 300000,
            'delivery_status' => ItemDeliveryStatus::READY_FOR_DELIVERY,
        ]);

        // تخته سوم که در کارخانه مانده (۴۰۰ هزار تومان)
        $this->item3 = OrderItem::create([
            'order_id'        => $this->order->id,
            'property_id'     => $property->id,
            'dimensions'      => 8,
            'quantity'        => 1,
            'unit_price'      => 50000,
            'sub_total'       => 400000,
            'delivery_status' => ItemDeliveryStatus::READY_FOR_DELIVERY,
        ]);
    }

    public function test_adjust_invoice_for_partial_delivery_updates_statuses_and_amounts(): void
    {
        // تحویل ۲ تخته (آیتم ۱ و ۲) و باقی ماندن تخته ۳ در کارخانه
        $deliveredIds = [$this->item1->id, $this->item2->id];

        $result = $this->invoiceService->adjustForPartialDelivery($this->order, $deliveredIds);

        // مبلغ تحویلی باید ۶۰۰,۰۰۰ تومان باشد (۳۰۰ + ۳۰۰)
        $this->assertEquals(600000, $result['delivered_amount']);
        // مبلغ مانده در کارخانه باید ۴۰۰,۰۰۰ تومان باشد
        $this->assertEquals(400000, $result['deferred_amount']);
        $this->assertEquals(2, $result['delivered_count']);
        $this->assertEquals(1, $result['delayed_count']);

        // بررسی وضعیت آیتم‌ها در دیتابیس
        $this->assertEquals(ItemDeliveryStatus::DELIVERED, $this->item1->fresh()->delivery_status);
        $this->assertEquals(ItemDeliveryStatus::DELIVERED, $this->item2->fresh()->delivery_status);
        $this->assertEquals(ItemDeliveryStatus::DELAYED_IN_FACTORY, $this->item3->fresh()->delivery_status);

        // فاکتور باید روی مبلغ ۶۰۰ هزار تومان تنظیم شده باشد
        $this->assertEquals(600000, (int) $result['invoice']->amount);
    }
}
