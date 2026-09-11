<?php

declare(strict_types=1);

namespace Tests\Feature\Driver;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Livewire\Driver\Order\Card;
use App\Livewire\Driver\Order\DeliverOrder;
use App\Livewire\Driver\Order\EditOrder;
use App\Models\Badge;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DriverCustomerBadgeAndCommentTest extends TestCase
{
    use RefreshDatabase;

    protected Driver $driver;
    protected Customer $customer;
    protected Order $order;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = Driver::create([
            'name'   => 'مسعود زمانی',
            'phone'  => '09121118844',
            'status' => 'active',
        ]);

        $this->admin = User::factory()->create();

        $this->customer = Customer::create([
            'name'  => 'پیمان معادی',
            'phone' => '09123337722',
        ]);

        $status = OrderStatus::create([
            'name'  => OrderStatusEnum::IN_COLLECTIVE_LIST->value,
            'label' => 'در لیست جمع‌آوری',
            'color' => 'amber',
        ]);

        OrderStatus::create([
            'name'  => OrderStatusEnum::DELIVERED_AND_PAID->value,
            'label' => 'تحویل شد',
            'color' => 'emerald',
        ]);

        $this->order = Order::create([
            'customer_id'       => $this->customer->id,
            'driver_id'         => $this->driver->id,
            'status_id'         => $status->id,
            'total'             => 600000,
            'time_apply_status' => now(),
        ]);
    }

    public function test_driver_card_shows_driver_visible_badges_and_hides_admin_confidential_badges(): void
    {
        $this->actingAs($this->driver, 'driver');

        $visibleBadge = Badge::create([
            'name'                 => 'مشتری خوش‌حساب',
            'slug'                 => 'good-customer',
            'color'                => 'success',
            'is_visible_to_driver' => true,
        ]);

        $confidentialBadge = Badge::create([
            'name'                 => 'پرونده حقوقی محرمانه',
            'slug'                 => 'legal-case',
            'color'                => 'danger',
            'is_visible_to_driver' => false,
        ]);

        $this->customer->badges()->attach([$visibleBadge->id, $confidentialBadge->id]);

        Livewire::test(Card::class, ['order' => $this->order])
            ->assertSuccessful()
            ->assertSee('مشتری خوش‌حساب')
            ->assertDontSee('پرونده حقوقی محرمانه');
    }

    public function test_driver_card_shows_only_driver_visible_comments(): void
    {
        $this->actingAs($this->driver, 'driver');

        // کامنت مجاز برای راننده
        $this->customer->adminComments()->create([
            'body'                 => 'سگ نگهبان در حیاط است، لطفاً احتیاط کنید.',
            'is_visible_to_driver' => true,
            'commenter_type'       => get_class($this->admin),
            'commenter_id'         => $this->admin->id,
        ]);

        // کامنت کاملاً محرمانه ادمین
        $this->customer->adminComments()->create([
            'body'                 => 'مشتری با مدیریت دفتر مشکل شخصی دارد.',
            'is_visible_to_driver' => false,
            'commenter_type'       => get_class($this->admin),
            'commenter_id'         => $this->admin->id,
        ]);

        Livewire::test(Card::class, ['order' => $this->order])
            ->assertSuccessful()
            ->assertSee('سگ نگهبان در حیاط است')
            ->assertDontSee('مشکل شخصی دارد');
    }

    public function test_inspection_and_delivery_screens_show_driver_visible_badges_and_alerts(): void
    {
        $this->actingAs($this->driver, 'driver');

        $badge = Badge::create([
            'name'                 => 'نیازمند تسویه نقدی',
            'slug'                 => 'cash-only',
            'color'                => 'warning',
            'is_visible_to_driver' => true,
        ]);

        $this->customer->badges()->attach($badge->id);

        $this->customer->adminComments()->create([
            'body'                 => 'قبل از تخلیه فرش، حتما تسویه کامل دریافت شود.',
            'is_visible_to_driver' => true,
            'commenter_type'       => get_class($this->admin),
            'commenter_id'         => $this->admin->id,
        ]);

        Invoice::create([
            'order_id'  => $this->order->id,
            'amount'    => 600000,
            'status'    => 'pending',
            'expire_at' => now()->addDays(5),
        ]);

        // ۱. بررسی در صفحه کارشناسی
        Livewire::test(EditOrder::class, ['order' => $this->order])
            ->assertSuccessful()
            ->assertSee('نیازمند تسویه نقدی')
            ->assertSee('قبل از تخلیه فرش، حتما تسویه کامل دریافت شود');

        // ۲. بررسی در صفحه تحویل و تسویه
        Livewire::test(DeliverOrder::class, ['order' => $this->order])
            ->assertSuccessful()
            ->assertSee('نیازمند تسویه نقدی')
            ->assertSee('قبل از تخلیه فرش، حتما تسویه کامل دریافت شود');
    }
}
