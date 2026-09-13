<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Models\Driver;
use App\Models\DriverLocationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DriverLocationTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'    => 'فرشید نوابی',
            'phone'   => '09121237766',
            'status'  => 'active',
            'car_tag' => '66 م 777 ایران 55',
        ]);
    }

    public function test_location_update_saves_speed_and_battery_and_creates_log_entry(): void
    {
        $this->actingAs($this->driver, 'driver');

        $response = $this->postJson('/dashboard/update-location', [
            'latitude'      => 35.7000,
            'longitude'     => 51.4000,
            'speed'         => 38.5,
            'battery_level' => 84,
        ]);

        $response->assertStatus(200);

        // ۱. بررسی جدول آخرین موقعیت
        $this->assertDatabaseHas('driver_locations', [
            'driver_id'     => $this->driver->id,
            'latitude'      => 35.7000,
            'longitude'     => 51.4000,
            'speed'         => 38.5,
            'battery_level' => 84,
        ]);

        // ۲. بررسی ثبت در جدول تاریخچه خط سیر
        $this->assertDatabaseHas('driver_location_logs', [
            'driver_id'     => $this->driver->id,
            'latitude'      => 35.7000,
            'longitude'     => 51.4000,
            'speed'         => 38.5,
            'battery_level' => 84,
        ]);
    }

    public function test_prune_command_deletes_location_logs_older_than_48_hours(): void
    {
        // رکورد ۲ روز و نیم پیش (باید حذف شود)
        DriverLocationLog::create([
            'driver_id'  => $this->driver->id,
            'latitude'   => 35.7000,
            'longitude'  => 51.4000,
            'created_at' => now()->subHours(60),
        ]);

        // رکورد ۱۲ ساعت پیش (باید بماند)
        $freshLog = DriverLocationLog::create([
            'driver_id'  => $this->driver->id,
            'latitude'   => 35.7010,
            'longitude'  => 51.4010,
            'created_at' => now()->subHours(12),
        ]);

        $this->assertEquals(2, DriverLocationLog::count());

        Artisan::call('driver:prune-locations', ['--hours' => 48]);

        $this->assertEquals(1, DriverLocationLog::count());
        $this->assertEquals($freshLog->id, DriverLocationLog::first()->id);
    }
}
