<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Livewire\Driver\Order\EditOrder;
use App\Models\CarpetColor;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class DriverInspectionTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;
    protected Order $order;
    protected Property $property;
    protected CarpetColor $color;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'   => 'سعید رحیمی',
            'phone'  => '09121112299',
            'status' => 'active',
        ]);

        $service = Service::create(['name' => 'شستشوی ویژه']);
        $serviceItem = ServiceItem::create([
            'service_id' => $service->id,
            'name'       => 'فرش دستباف',
        ]);

        $this->property = Property::create([
            'service_item_id' => $serviceItem->id,
            'name'            => 'اعلاشویی ابریشم',
            'unit'            => 'meter',
            'price'           => 100000,
        ]);

        $this->color = CarpetColor::create([
            'name' => 'کرم',
            'hex'  => '#f5f5dc',
        ]);

        $statusReserved = OrderStatus::create([
            'name'  => OrderStatusEnum::RESERVED->value,
            'label' => 'رزرو اولیه',
            'color' => 'slate',
        ]);

        OrderStatus::create([
            'name'  => OrderStatusEnum::CARPETS_RECEIVED->value,
            'label' => 'تحویل گرفته شد',
            'color' => 'indigo',
        ]);

        $customer = Customer::create(['name' => 'مهناز افشار', 'phone' => '09123334455']);

        $this->order = Order::create([
            'customer_id' => $customer->id,
            'driver_id'   => $this->driver->id,
            'status_id'   => $statusReserved->id,
            'total'       => 0,
        ]);
    }

    public function test_driver_inspection_screen_can_be_rendered(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(EditOrder::class, ['order' => $this->order])
            ->assertSuccessful()
            ->assertSee('مهناز افشار')
            ->assertSee('کد الصاقی تگ');
    }

    public function test_preset_dimensions_and_custom_calculator_recalculate_subtotal(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(EditOrder::class, ['order' => $this->order])
            ->set('inspectionItems.0.property_id', $this->property->id)
            ->call('applyPresetDimension', 0, 9.0) // فرش ۹ متری به نرخ ۱۰۰,۰۰۰ = ۹۰۰,۰۰۰
            ->assertSet('inspectionItems.0.dimensions', 9.0)
            ->assertSet('inspectionItems.0.sub_total', 900000);
    }

    public function test_defect_toggling_and_pins_are_recorded_on_order_item(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(EditOrder::class, ['order' => $this->order])
            ->call('toggleDefect', 0, 'tear')
            ->call('addDefectPin', 0, 45.5, 60.2, 'پارگی یا سوراخ')
            ->assertCount('inspectionItems.0.defects', 1)
            ->assertCount('inspectionItems.0.defect_pins', 1);
    }

    public function test_submit_inspection_updates_order_status_and_persists_items(): void
    {
        Queue::fake();
        $this->actingAs($this->driver, 'driver');

        Livewire::test(EditOrder::class, ['order' => $this->order])
            ->set('inspectionItems.0.property_id', $this->property->id)
            ->set('inspectionItems.0.carpet_color_id', $this->color->id)
            ->set('inspectionItems.0.tag_code', "TAG-{$this->order->id}-1")
            ->set('inspectionItems.0.dimensions', 12.0)
            ->set('inspectionItems.0.quantity', 1)
            ->set('driverNotes', 'فرش دارای رنگ‌دویدگی در ریشه است')
            ->call('submitInspection')
            ->assertHasNoErrors()
            ->assertRedirect(route('driver.orders'));

        $this->order->refresh();

        // بررسی تغییر وضعیت سفارش به تحویل شد (CARPETS_RECEIVED)
        $receivedStatusId = OrderStatus::where('name', OrderStatusEnum::CARPETS_RECEIVED->value)->value('id');
        $this->assertEquals($receivedStatusId, $this->order->status_id);
        $this->assertEquals(1200000, $this->order->total); // 12 * 100,000 = 1,200,000
        $this->assertNotNull($this->order->collected_at);

        // بررسی ثبت تگ در آیتم
        $this->assertDatabaseHas('order_items', [
            'order_id'    => $this->order->id,
            'property_id' => $this->property->id,
        ]);
    }
}
