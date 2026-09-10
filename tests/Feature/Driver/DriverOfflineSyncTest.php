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
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class DriverOfflineSyncTest extends TestCase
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
            'name'   => 'اصغر فرهادی',
            'phone'  => '09120001122',
            'status' => 'active',
        ]);

        $service = Service::create(['name' => 'خدمات ویژه']);
        $serviceItem = ServiceItem::create(['service_id' => $service->id, 'name' => 'فرش نفیس']);

        $this->property = Property::create([
            'service_item_id' => $serviceItem->id,
            'name'            => 'اعلاشویی اختصاصی',
            'unit'            => 'meter',
            'price'           => 120000,
        ]);

        $this->color = CarpetColor::create([
            'name' => 'گردویی',
            'hex'  => '#7b3f00',
        ]);

        $reserved = OrderStatus::create([
            'name'  => OrderStatusEnum::RESERVED->value,
            'label' => 'رزرو اولیه',
            'color' => 'slate',
        ]);

        OrderStatus::create([
            'name'  => OrderStatusEnum::CARPETS_RECEIVED->value,
            'label' => 'تحویل شد',
            'color' => 'indigo',
        ]);

        $customer = Customer::create(['name' => 'رویا نونهالی', 'phone' => '09124449911']);

        $this->order = Order::create([
            'customer_id' => $customer->id,
            'driver_id'   => $this->driver->id,
            'status_id'   => $reserved->id,
            'total'       => 0,
        ]);
    }

    public function test_offline_package_dispatched_via_event_syncs_successfully(): void
    {
        Queue::fake();
        $this->actingAs($this->driver, 'driver');

        $offlinePayload = [
            'order_id'     => $this->order->id,
            'driver_notes' => 'ثبت شده در حالت آفلاین پارکینگ منفی ۲',
            'items'        => [
                [
                    'id'                  => null,
                    'tag_code'            => "OFFLINE-{$this->order->id}-1",
                    'property_id'         => $this->property->id,
                    'carpet_color_id'     => $this->color->id,
                    'dimensions'          => 6.0,
                    'quantity'            => 1,
                    'unit_price'          => 120000,
                    'sub_total'           => 720000,
                    'is_custom_dimension' => false,
                    'defects'             => ['burn'],
                    'defect_pins'         => [
                        ['x' => 50.0, 'y' => 50.0, 'label' => 'سوختگی']
                    ],
                    'temp_photos'         => [],
                    'existing_photos'     => [],
                ],
            ],
        ];

        Livewire::test(EditOrder::class, ['order' => $this->order])
            ->dispatch('sync-offline-order', payload: $offlinePayload)
            ->assertHasNoErrors();

        $this->order->refresh();

        // تایید تغییر وضعیت و متراژ سفارش پس از بازیابی اتصال
        $receivedStatusId = OrderStatus::where('name', OrderStatusEnum::CARPETS_RECEIVED->value)->value('id');
        $this->assertEquals($receivedStatusId, $this->order->status_id);
        $this->assertEquals(720000, $this->order->total);

        // تایید ثبت دیدگاه و تگ آیتم
        $this->assertDatabaseHas('order_items', [
            'order_id'    => $this->order->id,
            'property_id' => $this->property->id,
        ]);

        $this->assertDatabaseHas('comments', [
            'commentable_id' => $this->order->id,
            'body'           => 'ثبت شده در حالت آفلاین پارکینگ منفی ۲',
        ]);
    }
}
