<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Filament\Pages\FactoryIntake;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatus;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class FactoryIntakeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Driver $driver;
    protected Order $order;
    protected OrderItem $item1;
    protected OrderItem $item2;
    protected OrderStatus $receivedStatus;
    protected OrderStatus $washingStatus;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn (): bool => true);

        $this->admin = User::factory()->create();

        $this->driver = Driver::create([
            'name'    => 'اصغر نصیری',
            'phone'   => '09121113355',
            'status'  => 'active',
            'car_tag' => '55 ص 666 ایران 44',
        ]);

        $this->receivedStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::CARPETS_RECEIVED->value],
            ['label' => 'تحویل راننده شد', 'color' => 'indigo']
        );

        $this->washingStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::SENT_TO_FACTORY_FOR_WASHING->value],
            ['label' => 'در حال شستشو در سالن', 'color' => 'cyan']
        );

        $customer = Customer::create(['name' => 'نادر ابراهیمی', 'phone' => '09124447788']);

        $service = Service::create(['name' => 'شستشوی عادی']);
        $serviceItem = ServiceItem::create(['service_id' => $service->id, 'name' => 'فرش دستباف']);
        $property = Property::create([
            'service_item_id' => $serviceItem->id,
            'name'            => 'شستشوی ویژه',
            'unit'            => 'meter',
            'price'           => 80000,
        ]);

        $this->order = Order::create([
            'customer_id'  => $customer->id,
            'driver_id'    => $this->driver->id,
            'status_id'    => $this->receivedStatus->id,
            'collected_at' => Carbon::today()->setTime(10, 0),
            'total'        => 1440000,
            'sub_total'    => 1440000,
        ]);

        $this->item1 = OrderItem::create([
            'order_id'    => $this->order->id,
            'property_id' => $property->id,
            'dimensions'  => 12,
            'quantity'    => 1,
            'unit_price'  => 80000,
            'sub_total'   => 960000,
            'options'     => ['tag_code' => "TAG-{$this->order->id}-1"],
        ]);

        $this->item2 = OrderItem::create([
            'order_id'    => $this->order->id,
            'property_id' => $property->id,
            'dimensions'  => 6,
            'quantity'    => 1,
            'unit_price'  => 80000,
            'sub_total'   => 480000,
            'options'     => ['tag_code' => "TAG-{$this->order->id}-2"],
        ]);
    }

    public function test_factory_intake_page_renders_successfully(): void
    {
        Livewire::actingAs($this->admin)
            ->test(FactoryIntake::class)
            ->assertSuccessful()
            ->assertSee('بارانداز و تحویل‌گیری فرش از راننده');
    }

    public function test_scanning_all_order_items_progresses_order_to_washing_status(): void
    {
        Livewire::actingAs($this->admin)
            ->test(FactoryIntake::class)
            ->set('selectedDriverId', $this->driver->id)
            ->assertSet('totalCarpetsInVan', 2)
            ->assertSet('unloadedCarpetsCount', 0)
            // اسکن اولین تخته فرش
            ->set('barcodeInput', "TAG-{$this->order->id}-1")
            ->call('processBarcode')
            ->assertDispatched('play-success-sound')
            // اسکن تخته دوم (آخرین فرش این سفارش)
            ->set('barcodeInput', "TAG-{$this->order->id}-2")
            ->call('processBarcode')
            ->assertDispatched('play-success-sound');

        $this->order->refresh();

        // وضعیت کل سفارش باید خودکار به «ورود به سالن شستشو» تغییر کند
        $this->assertEquals($this->washingStatus->id, $this->order->status_id);
        $this->assertNotNull($this->order->sent_to_factory_at);
    }

    public function test_invalid_barcode_dispatches_error_sound(): void
    {
        Livewire::actingAs($this->admin)
            ->test(FactoryIntake::class)
            ->set('barcodeInput', 'INVALID-TAG-9999')
            ->call('processBarcode')
            ->assertDispatched('play-error-sound');
    }
}
