<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\OrdersRelationManager;
use App\Models\Address;
use App\Models\CarpetColor;
use App\Models\Customer;
use App\Models\OrderStatus;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrdersRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Customer $customer;
    protected Address $address;
    protected Property $property;
    protected CarpetColor $color;
    protected OrderStatus $status;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();

        $this->customer = Customer::create([
            'name'  => 'آرش نیازی',
            'phone' => '09129990011',
        ]);

        $this->address = Address::create([
            'customer_id'       => $this->customer->id,
            'address'           => 'تهران، تجریش، خیابان دربند، پلاک ۴',
            'municipality_zone' => '1',
            'latitude'          => 35.8050,
            'longitude'         => 51.4250,
            'is_active'         => true,
        ]);

        $service = Service::create(['name' => 'شستشوی عادی']);
        $item = ServiceItem::create(['service_id' => $service->id, 'name' => 'فرش ماشینی']);

        $this->property = Property::create([
            'service_item_id' => $item->id,
            'name'            => 'شستشوی ممتاز',
            'unit'            => 'meter',
            'price'           => 150000,
        ]);

        $this->color = CarpetColor::create([
            'name' => 'سرمه‌ای',
            'hex'  => '#000080',
        ]);

        $this->status = OrderStatus::create([
            'name'     => 'in_collective_list',
            'label'    => 'در لیست جمع‌آوری',
            'color'    => 'amber',
            'has_time' => true,
        ]);
    }

    public function test_can_create_order_from_customer_relation_manager_without_virtual_column_error(): void
    {
        Livewire::actingAs($this->admin)
            ->test(OrdersRelationManager::class, [
                'ownerRecord' => $this->customer,
                'pageClass'   => EditCustomer::class,
            ])
            ->callTableAction('create', data: [
                'address_id'        => $this->address->id,
                'status_id'         => $this->status->id,
                'reservation_date'  => '2026-09-15',
                'reservation_time'  => '10:00:00',
                'in_person_delivery'=> false,
                'comment'           => 'مشتری تاکید دارد قبل از مراجعه تماس گرفته شود.',
                'items' => [
                    [
                        'property_id'     => $this->property->id,
                        'dimensions'      => '12',
                        'quantity'        => 1,
                        'unit_price'      => 150000,
                        'sub_total'       => 1800000,
                        'carpet_color_id' => $this->color->id,
                    ],
                ],
            ])
            ->assertHasNoTableActionErrors();

        // بررسی ذخیره‌سازی موفقیت‌آمیز در دیتابیس بدون ارور ستون مجازی
        $this->assertDatabaseHas('orders', [
            'customer_id' => $this->customer->id,
            'address_id'  => $this->address->id,
            'status_id'   => $this->status->id,
        ]);

        $order = $this->customer->orders()->latest('id')->first();
        $this->assertNotNull($order);
        $this->assertEquals('2026-09-15 10:00:00', $order->time_apply_status);

        // بررسی ثبت آیتم‌های سفارش
        $this->assertDatabaseHas('order_items', [
            'order_id'    => $order->id,
            'property_id' => $this->property->id,
        ]);
    }
}
