<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\AdminCommentsRelationManager;
use App\Models\Badge;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerBadgeIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        // احراز هویت بدون محدودیت برای ادمین در محیط تست فیلامنت
        Gate::before(fn (): bool => true);

        $this->admin = User::factory()->create();
        $this->customer = Customer::create([
            'name'  => 'فرامرز قریبیان',
            'phone' => '09123330011',
        ]);
    }

    public function test_can_attach_badge_to_customer_via_edit_form(): void
    {
        $badge = Badge::create([
            'name'  => 'خوش حساب',
            'slug'  => 'good-payer',
            'color' => 'success',
        ]);

        Livewire::actingAs($this->admin)
            ->test(EditCustomer::class, [
                'record' => $this->customer->getRouteKey(),
            ])
            ->fillForm([
                'badges' => [$badge->id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($this->customer->fresh()->badges->contains($badge->id));
    }

    public function test_admin_can_add_comment_with_driver_visibility_in_relation_manager(): void
    {
        Livewire::actingAs($this->admin)
            ->test(AdminCommentsRelationManager::class, [
                'ownerRecord' => $this->customer,
                'pageClass'   => EditCustomer::class,
            ])
            ->callTableAction('create', data: [
                'body'                 => 'هشدار: فاکتور را حتما در محل دریافت کنید.',
                'is_visible_to_driver' => true,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('comments', [
            'commentable_id'       => $this->customer->id,
            'commentable_type'     => Customer::class,
            'body'                 => 'هشدار: فاکتور را حتما در محل دریافت کنید.',
            'is_visible_to_driver' => true,
        ]);
    }
}
