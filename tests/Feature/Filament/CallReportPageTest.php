<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Pages\CallReport;
use App\Filament\Resources\CustomerResource\RelationManagers\CallLogsRelationManager;
use App\Models\CallLog;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CallReportPageTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        Storage::fake('local');
    }

    public function test_call_report_page_can_be_rendered(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CallReport::class)
            ->assertSuccessful();
    }

    public function test_call_report_lists_calls_with_correct_data(): void
    {
        $customer = Customer::create([
            'name'  => 'محمد حسینی',
            'phone' => '09121113344',
        ]);

        $callLog = CallLog::create([
            'customer_id'    => $customer->id,
            'caller_id'      => '09121113344',
            'extension'      => '102',
            'type'           => 'inbound',
            'duration'       => 125,
            'recording_file' => 'recordings/test.wav',
            'uniqueid'       => 'test-unique-id-9988',
        ]);

        Storage::disk('local')->put('recordings/test.wav', 'fake audio content');

        Livewire::actingAs($this->admin)
            ->test(CallReport::class)
            ->assertCanSeeTableRecords([$callLog])
            ->assertSee('محمد حسینی')
            ->assertSee('09121113344')
            ->assertSee('102')
            ->assertSee('02:05'); // 125 seconds = 02:05
    }

    public function test_customer_call_logs_relation_manager_renders_without_sql_errors(): void
    {
        $customer = Customer::create([
            'name'  => 'الهام کریمی',
            'phone' => '09359998877',
        ]);

        $callLog = CallLog::create([
            'customer_id' => $customer->id,
            'caller_id'   => '09359998877',
            'extension'   => '101',
            'type'        => 'missed',
            'duration'    => 0,
            'uniqueid'    => 'unique-relation-call-1',
        ]);

        Livewire::actingAs($this->admin)
            ->test(CallLogsRelationManager::class, [
                'ownerRecord' => $customer,
                'pageClass'   => \App\Filament\Resources\CustomerResource\Pages\EditCustomer::class,
            ])
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$callLog])
            ->assertSee('09359998877')
            ->assertSee('بی‌پاسخ');
    }
}
