<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Models\Driver;
use App\Models\Order;
use App\Models\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DriverMobileAppTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'     => 'حسین کاظمی',
            'phone'    => '09124445566',
            'status'   => 'active',
            'car_tag'  => '12 ب 345 ایران 11',
        ]);
    }

    public function test_guest_driver_is_redirected_to_login(): void
    {
        $response = $this->get(route('driver.orders'));
        $response->assertRedirect(route('login'));
    }

    public function test_driver_orders_page_renders_with_mobile_bottom_nav_and_pwa_manifest(): void
    {
        $this->actingAs($this->driver, 'driver');

        $response = $this->get(route('driver.orders'));

        $response->assertStatus(200);
        $response->assertSee('manifest-driver.json');
        $response->assertSee('پیشخوان');
        $response->assertSee('ماموریت‌ها');
        $response->assertSee('مسیر تردد');
        $response->assertSee('پروفایل');
    }

    public function test_pwa_manifest_file_exists_and_has_valid_json_structure(): void
    {
        $manifestPath = public_path('manifest-driver.json');
        $this->assertFileExists($manifestPath);

        $json = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($json);
        $this->assertEquals('standalone', $json['display']);
        $this->assertEquals('/dashboard', $json['start_url']);
    }

    public function test_driver_map_view_renders_successfully(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(\App\Livewire\Driver\MapView::class)
            ->assertSuccessful()
            ->assertSee('مسیر بهینه شیفت');
    }
}
