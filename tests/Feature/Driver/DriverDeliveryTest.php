<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Events\OrderLogCreated;
use App\Livewire\Driver\Order\DeliverOrder;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class DriverDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;
    protected Order $order;
    protected OrderItem $item;
    protected OrderStatus $distributionStatus;
    protected OrderStatus $deliveredStatus;
    protected OrderStatus $revisitingStatus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'   => 'کامران مقدسی',
            'phone'  => '09128889900',
            'status' => 'active',
        ]);

        $service = Service::create(['name' => 'شستشوی عادی']);
        $serviceItem = ServiceItem::create(['service_id' => $service->id, 'name' => 'فرش ماشینی']);
        $property = Property::create([
            'service_item_id' => $serviceItem->id,
            'name'            => 'شستشوی ویژه',
            'unit'            => 'meter',
            'price'           => 60000,
        ]);

        $this->distributionStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::IN_DISTRIBUTION_LIST->value,
            'label' => 'در لیست توزیع',
            'color' => 'sky',
        ]);

        $this->deliveredStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::DELIVERED_AND_PAID->value,
            'label' => 'تحویل و تسویه کامل',
            'color' => 'emerald',
        ]);

        $this->revisitingStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::REVISITING_DRIVER->value,
            'label' => 'مراجعه مجدد',
            'color' => 'rose',
        ]);

        $customer = Customer::create(['name' => 'پریسا صیادی', 'phone' => '09361114477']);

        $this->order = Order::create([
            'customer_id' => $customer->id,
            'driver_id'   => $this->driver->id,
            'status_id'   => $this->distributionStatus->id,
            'total'       => 720000, // 12 * 60,000 = 720,000
            'sub_total'   => 720000,
        ]);

        $this->item = OrderItem::create([
            'order_id'    => $this->order->id,
            'property_id' => $property->id,
            'dimensions'  => 12,
            'quantity'    => 1,
            'unit_price'  => 60000,
            'sub_total'   => 720000,
            'options'     => ['tag_code' => "{$this->order->id}-1"],
        ]);

        Invoice::create([
            'order_id'  => $this->order->id,
            'amount'    => 720000,
            'status'    => 'pending',
            'expire_at' => now()->addDays(7),
        ]);
    }

    public function test_deliver_screen_renders_with_item_checklist_and_payable_amount(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(DeliverOrder::class, ['order' => $this->order])
            ->assertSuccessful()
            ->assertSee('پریسا صیادی')
            ->assertSee('720,000 تومان')
            ->assertSee("{$this->order->id}-1");
    }

    public function test_pos_settlement_creates_transaction_and_marks_order_delivered(): void
    {
        Event::fake([OrderLogCreated::class]);
        $this->actingAs($this->driver, 'driver');

        Livewire::test(DeliverOrder::class, ['order' => $this->order])
            ->call('selectAllItems')
            ->set('paymentMethod', 'pos')
            ->set('posRrn', 'RRN-99887766')
            ->set('posBankName', 'سامان / سپ')
            ->call('finalizeDelivery')
            ->assertHasNoErrors()
            ->assertRedirect(route('driver.orders'));

        $this->order->refresh();

        // بررسی تغییر وضعیت سفارش به تحویل و تسویه
        $this->assertEquals($this->deliveredStatus->id, $this->order->status_id);

        // بررسی ایجاد تراکنش موفق
        $this->assertDatabaseHas('transactions', [
            'invoice_id'     => $this->order->invoice->id,
            'status'         => Transaction::STATUS_SUCCESS,
            'transaction_id' => 'RRN-99887766',
            'paid'           => 720000,
        ]);

        // بررسی تغییر وضعیت فاکتور به paid
        $this->assertEquals('paid', $this->order->invoice->fresh()->status);

        // بررسی انتشار رویداد نظرسنجی
        Event::assertDispatched(OrderLogCreated::class);
    }

    public function test_revisit_submission_updates_status_and_records_comment(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(DeliverOrder::class, ['order' => $this->order])
            ->set('showRevisitModal', true)
            ->set('revisitReason', 'not_home')
            ->set('revisitNotes', 'مشتری در دسترس نبود')
            ->call('submitRevisit')
            ->assertHasNoErrors()
            ->assertRedirect(route('driver.orders'));

        $this->order->refresh();

        $this->assertEquals($this->revisitingStatus->id, $this->order->status_id);

        $this->assertDatabaseHas('comments', [
            'commentable_id' => $this->order->id,
            'commentable_type' => Order::class,
        ]);
    }
}
