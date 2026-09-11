<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Badge;
use App\Models\Comment;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerBadgeAndCommentTest extends TestCase
{
    use RefreshDatabase;

    protected Customer $customer;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create([
            'name'  => 'سهراب سپهری',
            'phone' => '09121110099',
        ]);

        $this->admin = User::factory()->create();
    }

    public function test_can_attach_badges_to_customer_and_filter_driver_visibility(): void
    {
        $vipBadge = Badge::create([
            'name'                 => 'مشتری VIP',
            'slug'                 => 'vip',
            'color'                => 'warning',
            'icon'                 => 'heroicon-m-star',
            'is_visible_to_driver' => true,
        ]);

        $sensitiveBadge = Badge::create([
            'name'                 => 'پرخاشگر / بدقلق',
            'slug'                 => 'difficult',
            'color'                => 'danger',
            'icon'                 => 'heroicon-m-exclamation-triangle',
            'is_visible_to_driver' => false, // محرمانه فقط برای ادمین
        ]);

        $this->customer->badges()->attach([$vipBadge->id, $sensitiveBadge->id]);

        $this->assertCount(2, $this->customer->badges);
        $this->assertCount(1, $this->customer->driverVisibleBadges);
        $this->assertEquals('vip', $this->customer->driverVisibleBadges->first()->slug);
    }

    public function test_can_create_admin_comment_for_customer_with_driver_visibility_flag(): void
    {
        // یادداشت محرمانه ادمین
        $internalComment = $this->customer->adminComments()->create([
            'body'                 => 'دفعه قبل اعتراض بی‌مورد به کرایه داشت.',
            'is_visible_to_driver' => false,
            'commenter_type'       => get_class($this->admin),
            'commenter_id'         => $this->admin->id,
        ]);

        // یادداشت قابل مشاهده برای راننده
        $driverComment = $this->customer->adminComments()->create([
            'body'                 => 'زنگ واحد خراب است، قبل از رسیدن تلفنی هماهنگ شود.',
            'is_visible_to_driver' => true,
            'commenter_type'       => get_class($this->admin),
            'commenter_id'         => $this->admin->id,
        ]);

        $this->assertCount(2, $this->customer->adminComments);
        $this->assertCount(1, $this->customer->driverVisibleComments);
        $this->assertEquals($driverComment->id, $this->customer->driverVisibleComments->first()->id);
    }

    public function test_deleting_badge_removes_pivot_records_automatically(): void
    {
        $badge = Badge::create([
            'name'  => 'خوش حساب',
            'slug'  => 'good-payer',
            'color' => 'success',
        ]);

        $this->customer->badges()->attach($badge->id);
        $this->assertDatabaseHas('badge_customer', ['customer_id' => $this->customer->id, 'badge_id' => $badge->id]);

        $badge->delete();
        $this->assertDatabaseMissing('badge_customer', ['customer_id' => $this->customer->id, 'badge_id' => $badge->id]);
    }
}
