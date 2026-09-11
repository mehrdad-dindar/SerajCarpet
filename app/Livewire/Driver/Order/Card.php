<?php

declare(strict_types=1);

namespace App\Livewire\Driver\Order;

use App\Models\Address;
use App\Models\Comment;
use App\Models\Order;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

class Card extends Component
{
    use LivewireAlert;

    public Order $order;
    public ?int $stopNumber = null;
    public $mapUrl;
    public string $reason = '';
    public $comment;
    public bool $showForm = false;

    protected $rules = [
        'reason' => 'required|string|min:20|max:1200',
    ];

    public function toggleForm(): void
    {
        $this->showForm = ! $this->showForm;
    }

    public function mount(Order $order, ?int $stopNumber = null): void
    {
        $this->order = $order->loadMissing([
            'customer.driverVisibleBadges',
            'customer.driverVisibleComments.commenter',
            'address',
        ]);
        $this->stopNumber = $stopNumber;
        $this->getMapUrl();
        $this->comment = $this->getLastAdminComment();
    }

    public function render()
    {
        return view('livewire.driver.order.card');
    }

    private function getMapUrl(): void
    {
        if (isset($this->order->address)) {
            $lon = $this->order->address->longitude;
            $lat = $this->order->address->latitude;
            if ($lat && $lon) {
                $tileNumber = $this->getTileNumber($lon, $lat);
                $this->mapUrl = "https://tile.openstreetmap.org/{$tileNumber}.png";
                return;
            }
        }

        $this->mapUrl = 'https://boland.eu/media/catalog/product/cache/d6214b89674db9acedf5c68b5b049789/0/0/00181_1.webp';
    }

    private function getTileNumber($lon, $lat): string
    {
        $zoom = 15;
        $xtile = floor((($lon + 180) / 360) * pow(2, $zoom));
        $ytile = floor((1 - log(tan(deg2rad($lat)) + 1 / cos(deg2rad($lat))) / pi()) / 2 * pow(2, $zoom));
        return "{$zoom}/{$xtile}/{$ytile}";
    }

    public function customerCall(string $phone): Application|Redirector|RedirectResponse
    {
        return redirect('tel:+98' . intval($phone));
    }

    public function direction(int $addressId): void
    {
        $address = Address::find($addressId);
        if ($address && $address->latitude && $address->longitude) {
            $url = sprintf('https://nshn.ir/?lat=%s&lng=%s', $address->latitude, $address->longitude);
            $this->dispatch('openLink', ['url' => $url]);
        }
    }

    private function getLastAdminComment(): ?Comment
    {
        if ($this->order->comments()->exists()) {
            return $this->order->comments()->latest()->first();
        }
        return null;
    }
}
