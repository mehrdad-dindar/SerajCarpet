<?php

declare(strict_types=1);

namespace App\Livewire\Voip;

use App\Models\Customer;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\On;
use Livewire\Component;

class ScreenPopModal extends Component
{
    public bool $isOpen = false;
    public ?array $activeCall = null;
    public string $customerUrl = '';
    public string $callStatus = 'ringing'; // 'ringing' | 'connected'
    public ?int $startTime = null;
    public array $dismissedCalls = [];

    public function mount(): void
    {
        $this->checkActiveCalls();
    }

    public function checkActiveCalls(): void
    {
        $callData = Cache::get('latest_voip_incoming_call');

        if ($callData && ! in_array($callData['call_log_id'] ?? null, $this->dismissedCalls, true)) {
            $isNewCall = ($this->activeCall['call_log_id'] ?? null) !== ($callData['call_log_id'] ?? null);
            $statusChanged = ($this->callStatus !== ($callData['status'] ?? 'ringing'));

            if (! $this->isOpen || $isNewCall || $statusChanged) {
                $this->activeCall = $callData;
                $this->customerUrl = $this->resolveCustomerUrl($callData);
                $this->activeCall['customer_url'] = $this->customerUrl;
                $this->callStatus = $callData['status'] ?? 'ringing';
                $this->startTime = $callData['start_time'] ?? null;
                $this->isOpen = true;

                $this->dispatch('call-state-synced', [
                    'activeCall'  => $this->activeCall,
                    'customerUrl' => $this->customerUrl,
                    'callStatus'  => $this->callStatus,
                    'startTime'   => $this->startTime,
                ]);
            }
        }
    }

    public function answerCallOnServer(int $startTime): void
    {
        $this->callStatus = 'connected';
        $this->startTime = $startTime;

        $callData = Cache::get('latest_voip_incoming_call');
        if ($callData) {
            $callData['status'] = 'connected';
            $callData['start_time'] = $startTime;
            Cache::put('latest_voip_incoming_call', $callData, now()->addMinutes(30));
        }
    }

    #[On('echo:voip-calls,.incoming.call')]
    #[On('echo:voip-calls,incoming.call')]
    public function onIncomingCall(array $event): void
    {
        $this->activeCall = $event;
        $this->customerUrl = $this->resolveCustomerUrl($event);
        $this->activeCall['customer_url'] = $this->customerUrl;

        $this->callStatus = 'ringing';
        $this->isOpen = true;

        $this->dispatch('call-state-synced', [
            'activeCall'  => $this->activeCall,
            'customerUrl' => $this->customerUrl,
            'callStatus'  => 'ringing',
            'startTime'   => null,
        ]);
    }

    public function closePopup(): void
    {
        if ($this->activeCall && isset($this->activeCall['call_log_id'])) {
            $this->dismissedCalls[] = $this->activeCall['call_log_id'];
        }

        Cache::forget('latest_voip_incoming_call');

        $this->isOpen = false;
        $this->activeCall = null;
        $this->customerUrl = '';
        $this->callStatus = 'ringing';
        $this->startTime = null;
        $this->dispatch('stop-ringtone');
    }

    private function resolveCustomerUrl(array $data): string
    {
        if (! empty($data['customer_url'])) {
            return (string) $data['customer_url'];
        }

        $customerId = $data['customer']['id'] ?? null;
        $callerId = $data['caller_id'] ?? '';

        if ($customerId) {
            return route('filament.admin.resources.customers.edit', ['record' => $customerId]);
        }

        return route('filament.admin.resources.orders.create', ['phone' => $callerId]);
    }

    public function render()
    {
        return view('livewire.voip.screen-pop-modal');
    }
}
