<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Livewire\Driver\Panel;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\OptimizedRoute;
use App\Models\Order;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DriverDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;
    protected OrderStatus $collectiveStatus;
    protected OrderStatus $deliveredStatus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'    => 'علیرضا اسدی',
            'phone'   => '09127778899',
            'status'  => 'active',
            'car_tag' => '33 ج 444 ایران 22',
        ]);

        $this->collectiveStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::IN_COLLECTIVE_LIST->value,
            'label' => 'در لیست جمع‌آوری',
            'color' => 'amber',
        ]);

        $this->deliveredStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::DELIVERED_AND_PAID->value,
            'label' => 'تحویل و تسویه',
            'color' => 'emerald',
        ]);
    }

    public function test_driver_dashboard_renders_successfully_for_authenticated_driver(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(Panel::class)
            ->assertSuccessful()
            ->assertSee('آماده / آنلاین')
            ->assertSee('فرصت انجام سفارشات');
    }

    public function test_driver_can_toggle_presence_status(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(Panel::class)
            ->call('updateDriverStatus', 'break')
            ->assertSet('driverStatus', 'break');

        $this->assertDatabaseHas('drivers', [
            'id'     => $this->driver->id,
            'status' => 'break',
        ]);

        Livewire::test(Panel::class)
            ->call('updateDriverStatus', 'offline')
            ->assertSet('driverStatus', 'offline');

        $this->assertDatabaseHas('drivers', [
            'id'     => $this->driver->id,
            'status' => 'offline',
        ]);
    }

    public function test_dashboard_identifies_next_destination_order_accurately(): void
    {
        $this->actingAs($this->driver, 'driver');

        $customer = Customer::create(['name' => 'بهرام رادان', 'phone' => '09121239876']);
        $address = Address::create([
            'customer_id'       => $customer->id,
            'address'           => 'تهران، خیابان شریعتی، پلاک ۱۰',
            'municipality_zone' => '3',
            'latitude'          => 35.7500,
            'longitude'         => 51.4300,
            'is_active'         => true,
        ]);

        $order = Order::create([
            'customer_id'       => $customer->id,
            'address_id'        => $address->id,
            'driver_id'         => $this->driver->id,
            'status_id'         => $this->collectiveStatus->id,
            'time_apply_status' => Carbon::now(),
            'total'             => 450000,
        ]);

        $currentShift = shiftSettings()->getCurrentShift();

        OptimizedRoute::create([
            'driver_id' => $this->driver->id,
            'shift'     => $currentShift,
            'orders'    => [$order->id],
        ]);

        Livewire::test(Panel::class)
            ->assertSuccessful()
            ->assertSee('مقصد اولویت‌دار بعدی')
            ->assertSee('بهرام رادان')
            ->assertSee('شروع مسیریابی');
    }
}
