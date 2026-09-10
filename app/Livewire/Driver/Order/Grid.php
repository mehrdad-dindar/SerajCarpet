<?php

namespace App\Livewire\Driver\Order;

use App\Models\Order;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Livewire\Component;

class Grid extends Component
{
    public $orders = [];
    protected $listeners = ['refreshOrderList' => '$refresh'];

    public function render()
    {
        return view('livewire.driver.order.grid')->with([
            "arrangedOrders" => $this->getOrders()
        ]);
    }

    private function getOrders()
    {
        if (empty($this->orders) || !is_array($this->orders)) {
            return collect();
        }

        $validIds = array_filter(array_map('intval', $this->orders));
        if (empty($validIds)) {
            return collect();
        }

        return Order::whereIn('id', $validIds)
            ->whereHas(
                'status',
                fn ($q) => $q->whereIn('name', [
                    OrderStatus::RESERVED,
                    OrderStatus::IN_DISTRIBUTION_LIST,
                    OrderStatus::IN_COLLECTIVE_LIST,
                    OrderStatus::REVISITING_DRIVER
                ])
            )
            ->whereDate('time_apply_status', Carbon::today())
            ->orderByRaw('FIELD(id, ' . implode(',', $validIds) . ')')
            ->get();
    }
}
