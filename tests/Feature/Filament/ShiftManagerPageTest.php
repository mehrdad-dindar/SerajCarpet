<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Filament\Pages\ShiftManager;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\User;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShiftManagerPageTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected OrderStatus $reservedStatus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();

        $this->reservedStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::RESERVED->value,
            'label' => 'رزرو اولیه',
            'color' => 'slate',
        ]);
    }

    public function test_shift_manager_page_renders_successfully(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ShiftManager::class)
            ->assertSuccessful()
            ->assertActionExists('movePendingOrdersNow');
    }

    public function test_manual_move_action_transfers_overdue_orders(): void
    {
        $customer = Customer::create([
            'name'  => 'مشتری تست انتقال دستی',
            'phone' => '09121114455',
        ]);

        $order = Order::create([
            'customer_id'       => $customer->id,
            'status_id'         => $this->reservedStatus->id,
            'time_apply_status' => Carbon::today('Asia/Tehran')->setTime(9, 30),
            'collected_at'      => null,
        ]);

        $settings = app(ShiftSettings::class);
        $settings->movable_status_ids = [$this->reservedStatus->id];
        $settings->save();

        Livewire::actingAs($this->admin)
            ->test(ShiftManager::class)
            ->callAction('movePendingOrdersNow', [
                'end_of_shift' => '11:00',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('انتقال سفارشات انجام شد');

        $order->refresh();

        $this->assertNotEquals(
            '09:30',
            Carbon::parse($order->time_apply_status)->format('H:i')
        );
    }
}
