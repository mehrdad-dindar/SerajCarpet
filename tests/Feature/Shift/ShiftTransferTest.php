<?php

declare(strict_types=1);

namespace Tests\Feature\Shift;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Jobs\MoveOrdersToNextShift;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\User;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftTransferTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected OrderStatus $reservedStatus;
    protected OrderStatus $receivedStatus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();

        $this->reservedStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::RESERVED->value,
            'label' => 'رزرو اولیه',
            'color' => 'slate',
        ]);

        $this->receivedStatus = OrderStatus::create([
            'name'  => OrderStatusEnum::CARPETS_RECEIVED->value,
            'label' => 'تحویل گرفته شد',
            'color' => 'indigo',
        ]);
    }

    public function test_overdue_orders_are_moved_to_next_shift(): void
    {
        $customer = Customer::create(['name' => 'تست شیفت', 'phone' => '09120000000']);

        // سفارش معوقه ساعت ۱۰ صبح
        $overdueOrder = Order::create([
            'customer_id'       => $customer->id,
            'status_id'         => $this->reservedStatus->id,
            'time_apply_status' => Carbon::today('Asia/Tehran')->setTime(10, 0),
            'collected_at'      => null,
        ]);

        // سفارش تحویل‌شده که نباید جابجا شود
        $collectedOrder = Order::create([
            'customer_id'       => $customer->id,
            'status_id'         => $this->receivedStatus->id,
            'time_apply_status' => Carbon::today('Asia/Tehran')->setTime(10, 0),
            'collected_at'      => Carbon::now(),
        ]);

        $settings = app(ShiftSettings::class);
        $settings->auto_move_enabled = true;
        $settings->movable_status_ids = [$this->reservedStatus->id];
        $settings->save();

        // اجرای جاب با فرض پایان شیفت ساعت ۱۱:۰۰
        $job = new MoveOrdersToNextShift('11:00');
        $job->handle($settings);

        $overdueOrder->refresh();
        $collectedOrder->refresh();

        // بررسی اینکه زمان سفارش معوقه تغییر کرده ولی سفارش تحویل‌شده ثابت مانده
        $this->assertNotEquals(
            '10:00',
            Carbon::parse($overdueOrder->time_apply_status)->format('H:i')
        );

        $this->assertEquals(
            '10:00',
            Carbon::parse($collectedOrder->time_apply_status)->format('H:i')
        );
    }
}
