<?php

declare(strict_types=1);

namespace Tests\Feature\Shift;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Jobs\MoveOrdersToNextShift;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Settings\ShiftSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftRecoveryIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_overdue_orders_from_past_days_and_today_are_moved_without_crash(): void
    {
        $status = OrderStatus::create([
            'name'  => OrderStatusEnum::IN_COLLECTIVE_LIST->value,
            'label' => 'لیست جمع‌آوری',
            'color' => 'amber',
        ]);

        $customer = Customer::create([
            'name'  => 'مشتری بحران صف',
            'phone' => '09129990000',
        ]);

        // ۱. سفارشی که از دیروز معوق مانده است
        $yesterdayOrder = Order::create([
            'customer_id'       => $customer->id,
            'status_id'         => $status->id,
            'time_apply_status' => Carbon::yesterday('Asia/Tehran')->setTime(10, 0),
            'collected_at'      => null,
        ]);

        // ۲. سفارشی که امروز ساعت ۱۰ صبح معوق شده است
        $todayOrder = Order::create([
            'customer_id'       => $customer->id,
            'status_id'         => $status->id,
            'time_apply_status' => Carbon::today('Asia/Tehran')->setTime(10, 0),
            'collected_at'      => null,
        ]);

        $settings = app(ShiftSettings::class);
        $settings->auto_move_enabled = true;
        $settings->movable_status_ids = [$status->id];
        $settings->save();

        // اجرای جاب پایان شیفت ساعت ۱۱:۰۰
        $job = new MoveOrdersToNextShift('11:00', force: true);
        $moved = $job->handle($settings);

        $this->assertEquals(2, $moved);

        $yesterdayOrder->refresh();
        $todayOrder->refresh();

        $this->assertFalse(Carbon::parse($yesterdayOrder->time_apply_status)->isYesterday());
        $this->assertNotEquals('10:00', Carbon::parse($todayOrder->time_apply_status)->format('H:i'));
    }
}
