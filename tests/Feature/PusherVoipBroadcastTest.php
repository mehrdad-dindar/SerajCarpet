<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\IncomingCall;
use App\Models\Customer;
use App\Models\User;
use App\Services\CallService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PusherVoipBroadcastTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_incoming_call_triggers_pusher_broadcast_event_successfully(): void
    {
        Event::fake([IncomingCall::class]);

        $customer = Customer::create([
            'name'  => 'مشتری آزمایشی سراج',
            'phone' => '09129876543',
        ]);

        $payload = [
            'caller_id' => '09129876543',
            'extension' => '104',
        ];

        $response = $this->postJson('/api/voip/test-pusher', $payload);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'channel' => 'voip-calls',
                'event'   => 'incoming.call',
            ]);

        $this->assertDatabaseHas('call_logs', [
            'caller_id'   => '09129876543',
            'customer_id' => $customer->id,
            'extension'   => '104',
            'type'        => 'inbound',
        ]);

        Event::assertDispatched(IncomingCall::class, function (IncomingCall $event) use ($customer) {
            $channels = $event->broadcastOn();
            return $channels[0]->name === 'voip-calls'
                && $event->broadcastAs() === 'incoming.call'
                && ($event->broadcastWith()['customer']['id'] ?? null) === $customer->id;
        });
    }

    public function test_incoming_call_creates_call_log_for_unknown_number(): void
    {
        Event::fake([IncomingCall::class]);

        $payload = [
            'caller_id' => '09350000000',
            'extension' => '101',
        ];

        $response = $this->postJson('/api/voip/test-pusher', $payload);

        $response->assertStatus(200);

        $this->assertDatabaseHas('call_logs', [
            'caller_id'   => '09350000000',
            'customer_id' => null,
            'extension'   => '101',
        ]);

        Event::assertDispatched(IncomingCall::class);
    }
}
