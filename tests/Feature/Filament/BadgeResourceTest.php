<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Resources\BadgeResource;
use App\Filament\Resources\BadgeResource\Pages\CreateBadge;
use App\Filament\Resources\BadgeResource\Pages\ListBadges;
use App\Models\Badge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BadgeResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
    }

    public function test_can_render_badges_list_page(): void
    {
        $badge = Badge::create([
            'name'  => 'مشتری طلایی',
            'slug'  => 'golden-customer',
            'color' => 'warning',
        ]);

        Livewire::actingAs($this->admin)
            ->test(ListBadges::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$badge])
            ->assertSee('مشتری طلایی');
    }

    public function test_can_create_new_badge_via_filament_form(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CreateBadge::class)
            ->fillForm([
                'name'                 => 'مشتری پرخاشگر',
                'slug'                 => 'aggressive-customer',
                'color'                => 'danger',
                'icon'                 => 'heroicon-m-exclamation-triangle',
                'is_visible_to_driver' => true,
                'description'          => 'نیازمند احتیاط در تسویه حساب',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('badges', [
            'name'                 => 'مشتری پرخاشگر',
            'slug'                 => 'aggressive-customer',
            'color'                => 'danger',
            'is_visible_to_driver' => true,
        ]);
    }
}
