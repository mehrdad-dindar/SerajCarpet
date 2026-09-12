<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Enums\ItemDeliveryStatus;
use App\Enums\OrderStatus as OrderStatusEnum;
use App\Livewire\Driver\Order\DeliverOrder;
use App\Livewire\Driver\Order\EditOrder;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class DriverSignatureAndPartialDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;
    protected Customer $customer;
    protected Order $order;
    protected OrderItem $item1;
    protected OrderItem $item2;
    protected OrderStatus $distributionStatus;
    protected OrderStatus $partiallyDeliveredStatus;
    protected OrderStatus $deliveredStatus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'   => 'سعید پیردوست',
            'phone'  => '09121110055',
            'status' => 'active',
        ]);

        $this->customer = Customer::create([
            'name'  => 'شهاب حسینی',
            'phone' => '09129995544',
        ]);

        $service = Service::create(['name' => 'شستشوی ویژه']);
        $serviceItem = ServiceItem::create(['service_id' => $service->id, 'name' => 'فرش ابریشم']);
        $property = Property::create([
            'service_item_id' => $serviceItem->id,
            'name'            => 'اعلاشویی',
            'unit'            => 'meter',
            'price'           => 100000,
        ]);

        // استفاده از firstOrCreate برای جلوگیری از درج رکوردهای تکراری
        $this->distributionStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::IN_DISTRIBUTION_LIST->value],
            ['label' => 'در لیست توزیع', 'color' => 'sky']
        );

        $this->partiallyDeliveredStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::PARTIALLY_DELIVERED->value],
            ['label' => 'تحویل ناقص (دارای کسری)', 'color' => 'warning']
        );

        $this->deliveredStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::DELIVERED_AND_PAID->value],
            ['label' => 'تحویل کامل', 'color' => 'emerald']
        );

        OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::CARPETS_RECEIVED->value],
            ['label' => 'تحویل شد به راننده', 'color' => 'indigo']
        );

        $this->order = Order::create([
            'customer_id' => $this->customer->id,
            'driver_id'   => $this->driver->id,
            'status_id'   => $this->distributionStatus->id,
            'total'       => 1800000,
            'sub_total'   => 1800000,
        ]);

        // ایجاد دو تخته فرش (هر کدام ۹۰۰ هزار تومان)
        $this->item1 = OrderItem::create([
            'order_id'        => $this->order->id,
            'property_id'     => $property->id,
            'dimensions'      => 9,
            'quantity'        => 1,
            'unit_price'      => 100000,
            'sub_total'       => 900000,
            'delivery_status' => ItemDeliveryStatus::READY_FOR_DELIVERY,
        ]);

        $this->item2 = OrderItem::create([
            'order_id'        => $this->order->id,
            'property_id'     => $property->id,
            'dimensions'      => 9,
            'quantity'        => 1,
            'unit_price'      => 100000,
            'sub_total'       => 900000,
            'delivery_status' => ItemDeliveryStatus::READY_FOR_DELIVERY,
        ]);

        Invoice::create([
            'order_id'  => $this->order->id,
            'amount'    => 1800000,
            'status'    => 'pending',
            'expire_at' => now()->addDays(7),
        ]);
    }

    public function test_driver_can_submit_partial_delivery_and_record_signature(): void
    {
        $this->actingAs($this->driver, 'driver');

        // تصویر تستی کوچک Base64 برای امضا
        $fakeSignature = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        Livewire::test(DeliverOrder::class, ['order' => $this->order])
            ->call('setItemDecision', $this->item1->id, 'delivered')
            ->call('setItemDecision', $this->item2->id, 'delayed') // تخته دوم در کارخانه مانده
            ->assertSet('remainingPayable', 900000) // مبلغ فقط برای تخته اول
            ->set('paymentMethod', 'pos')
            ->set('posRrn', 'POS-RRN-776655')
            ->set('customerSignatureBase64', $fakeSignature)
            ->call('finalizeDelivery')
            ->assertHasNoErrors()
            ->assertRedirect(route('driver.orders'));

        $this->order->refresh();

        // وضعیت سفارش باید تحویل ناقص باشد
        $this->assertEquals($this->partiallyDeliveredStatus->id, $this->order->status_id);

        // بررسی وضعیت تخته‌ها
        $this->assertEquals(ItemDeliveryStatus::DELIVERED, $this->item1->fresh()->delivery_status);
        $this->assertEquals(ItemDeliveryStatus::DELAYED_IN_FACTORY, $this->item2->fresh()->delivery_status);

        // مبلغ فاکتور باید به ۹۰۰,۰۰۰ تومان تعدیل شده باشد
        $this->assertEquals(900000, (int) $this->order->invoice->fresh()->amount);

        // بررسی ذخیره شدن فایل امضای تحویل در مدیا لایبرری
        $signatureMedia = $this->order->getFirstMedia('delivery_signature');
        $this->assertNotNull($signatureMedia);
        $this->assertTrue($signatureMedia->getCustomProperty('is_partial'));
    }
}
