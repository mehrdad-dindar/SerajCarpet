<?php

namespace App\Livewire\Driver;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Application;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title("سفارشات")]
class Orders extends Component
{
    public $opRoute;
    public $shift;
    public $shiftTitle;
    public array $orders = [];

    protected $listeners = ['refreshOrderList'];

    public function mount()
    {
        $this->shift = shiftSettings()->getCurrentShift();
        $this->shiftTitle = shiftSettings()->getCurrentShiftTitle();
        $this->opRoute = $this->getDriverRoute();
        $this->getOrders();
    }

    public function refreshOrderList()
    {
        $this->mount();
    }

    private function getDriverRoute()
    {
        $driver = auth('driver')->user();
        if (!$driver) {
            return null;
        }

        return $driver->optimizedRoutes()
            ->where('shift', $this->shift)
            ->first();
    }

    private function getOrders(): void
    {
        if (!is_null($this->opRoute) && is_array($this->opRoute->orders)) {
            $this->orders = $this->opRoute->orders;
        } else {
            $this->orders = [];
        }
    }

    #[Layout('driver.layouts.app')]
    public function render(): Application|Factory|View|\Illuminate\View\View
    {
        return view('livewire.driver.orders');
    }

    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => verta($value)->format('d F Y - H:i'),
        );
    }
}
