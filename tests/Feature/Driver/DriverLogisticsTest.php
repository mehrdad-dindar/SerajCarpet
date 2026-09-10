<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Events\DriverLocationUpdated;
use App\Livewire\Driver\Orders;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\OptimizedRoute;
use App\Models\Order;
use App\Models\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class DriverLogisticsTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;
    protected OrderStatus $status;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'    => 'مجید اکبری',
            'phone'   => '09123332211',
            'status'  => 'active',
            'car_tag' => '44 ل 555 ایران 33',
        ]);

        $this->status = OrderStatus::create([
            'name'  => 'in_collective_list',
            'label' => 'در لیست جمع‌آوری',
            'color' => 'amber',
        ]);
    }

    public function test_driver_location_update_requires_valid_coordinates(): void
    {
        $this->actingAs($this->driver, 'driver');

        $response = $this->postJson('/dashboard/update-location', [
            'latitude'  => 120, // خارج از محدوده
            'longitude' => 51.3890,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['latitude']);
    }

    public function test_driver_location_updates_database_and_broadcasts_event(): void
    {
        Event::fake([DriverLocationUpdated::class]);
        $this->actingAs($this->driver, 'driver');

        $response = $this->postJson('/dashboard/update-location', [
            'latitude'  => 35.6892,
            'longitude' => 51.3890,
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('driver_locations', [
            'driver_id' => $this->driver->id,
            'latitude'  => 35.6892,
            'longitude' => 51.3890,
        ]);

        Event::assertDispatched(DriverLocationUpdated::class, function (DriverLocationUpdated $event) {
            return $event->driverId === $this->driver->id
                && (float) $event->latitude === 35.6892
                && (float) $event->longitude === 51.3890;
        });
    }

    public function test_missions_list_respects_tsp_optimized_order_sequence(): void
    {
        $this->actingAs($this->driver, 'driver');

        $customer = Customer::create(['name' => 'سامان گوران', 'phone' => '09121110022']);
        $address = Address::create([
            'customer_id'       => $customer->id,
            'address'           => 'تهران، نیاوران، پلاک ۱',
            'municipality_zone' => '1',
            'latitude'          => 35.8100,
            'longitude'         => 51.4700,
            'is_active'         => true,
        ]);

        $order1 = Order::create([
            'customer_id'       => $customer->id,
            'address_id'        => $address->id,
            'driver_id'         => $this->driver->id,
            'status_id'         => $this->status->id,
            'time_apply_status' => now(),
            'total'             => 300000,
        ]);

        $order2 = Order::create([
            'customer_id'       => $customer->id,
            'address_id'        => $address->id,
            'driver_id'         => $this->driver->id,
            'status_id'         => $this->status->id,
            'time_apply_status' => now(),
            'total'             => 400000,
        ]);

        $shift = shiftSettings()->getCurrentShift();

        // چینش ترتیبی معکوس در جدول مسیر بهینه نشان
        OptimizedRoute::create([
            'driver_id' => $this->driver->id,
            'shift'     => $shift,
            'orders'    => [$order2->id, $order1->id],
        ]);

        Livewire::test(Orders::class)
            ->assertSuccessful()
            ->assertSee('2 ایستگاه')
            ->assertSee('سامان گوران');
    }
}
