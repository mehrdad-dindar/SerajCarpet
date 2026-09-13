<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Livewire\Driver\Order\Card;
use App\Models\Badge;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Order;
use App\Models\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DriverCardActionsTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;
    protected Order $order;
    protected Customer $customer;
    protected OrderStatus $receivedStatus;
    protected OrderStatus $deliveredStatus;
    protected OrderStatus $revisitingStatus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'   => 'علی صالحی',
            'phone'  => '09121114433',
            'status' => 'active',
        ]);

        $this->receivedStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::CARPETS_RECEIVED->value],
            ['label' => 'تحویل گرفته شد', 'color' => 'indigo']
        );

        $this->deliveredStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::DELIVERED_AND_PAID->value],
            ['label' => 'تحویل و تسویه', 'color' => 'emerald']
        );

        $this->revisitingStatus = OrderStatus::firstOrCreate(
            ['name' => OrderStatusEnum::REVISITING_DRIVER->value],
            ['label' => 'مراجعه مجدد', 'color' => 'rose']
        );

        $this->customer = Customer::create(['name' => 'سعید راد', 'phone' => '09125554433']);

        $this->order = Order::create([
            'customer_id' => $this->customer->id,
            'driver_id'   => $this->driver->id,
            'status_id'   => $this->receivedStatus->id,
            'total'       => 500000,
        ]);
    }

    public function test_driver_can_mark_order_as_carpets_received(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(Card::class, ['order' => $this->order])
            ->call('carpetsReceived')
            ->assertDispatched('refreshOrderList');

        $this->order->refresh();
        $this->assertEquals($this->receivedStatus->id, $this->order->status_id);
        $this->assertNotNull($this->order->collected_at);
    }

    public function test_driver_can_mark_order_as_delivered_and_paid(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(Card::class, ['order' => $this->order])
            ->call('deliveredAndPaid')
            ->assertDispatched('refreshOrderList');

        $this->order->refresh();
        $this->assertEquals($this->deliveredStatus->id, $this->order->status_id);
    }

    public function test_driver_can_add_comment_to_order_from_card(): void
    {
        $this->actingAs($this->driver, 'driver');

        Livewire::test(Card::class, ['order' => $this->order])
            ->set('newComment', 'مشتری تقاضای تغییر ساعت تحویل را داشت')
            ->call('addDriverComment')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('comments', [
            'commentable_id'       => $this->order->id,
            'commentable_type'     => Order::class,
            'body'                 => 'مشتری تقاضای تغییر ساعت تحویل را داشت',
            'is_visible_to_driver' => true,
        ]);
    }

    public function test_card_resolves_badge_color_and_icon_properly(): void
    {
        $this->actingAs($this->driver, 'driver');

        $badge = Badge::create([
            'name'                 => 'مشتری VIP',
            'slug'                 => 'vip',
            'color'                => 'warning',
            'icon'                 => 'heroicon-m-star',
            'is_visible_to_driver' => true,
        ]);

        $this->customer->badges()->attach($badge->id);

        $component = Livewire::test(Card::class, ['order' => $this->order]);

        $component->assertSuccessful()
            ->assertSee('مشتری VIP');

        $colorClasses = $component->instance()->getBadgeColorClasses($badge->color);
        $this->assertStringContainsString('amber', $colorClasses);

        $iconSvg = $component->instance()->getBadgeIconSvg($badge->icon);
        $this->assertStringContainsString('svg', $iconSvg);
    }
}
