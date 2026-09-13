<?php

declare(strict_types=1);

namespace App\Livewire\Driver\Order;

use App\Enums\OrderStatus as OrderStatusEnum;
use App\Models\Address;
use App\Models\Comment;
use App\Models\Order;
use App\Models\OrderStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\DB;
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
        'reason' => 'required|string|min:4|max:1200',
    ];

    protected $messages = [
        'reason.required' => 'علت عدم انجام یا مراجعه مجدد الزامی است.',
        'reason.min'      => 'توضیحات باید حداقل ۴ کاراکتر باشد.',
    ];

    public function mount(Order $order, ?int $stopNumber = null): void
    {
        $this->order = $order->loadMissing([
            'customer.driverVisibleBadges',
            'customer.driverVisibleComments.commenter',
            'address',
            'comments',
        ]);
        $this->stopNumber = $stopNumber;
        $this->getMapUrl();
        $this->comment = $this->getLastAdminComment();
    }

    /**
     * تغییر وضعیت سریع: تحویل گرفته شد توسط راننده
     */
    public function carpetsReceived(): void
    {
        DB::transaction(function () {
            $statusId = OrderStatus::where('name', OrderStatusEnum::CARPETS_RECEIVED->value)->value('id')
                ?? OrderStatus::first()->id;

            $this->order->update([
                'status_id'    => $statusId,
                'collected_at' => Carbon::now(),
            ]);

            activity('order')
                ->causedBy(auth('driver')->user())
                ->performedOn($this->order)
                ->log('تحویل گرفته شد توسط راننده (بارگیری در وانت)');
        });

        $this->dispatch('refreshOrderList');
        $this->alert('success', "سفارش #{$this->order->id} با موفقیت تحویل گرفته شد.");
    }

    /**
     * تغییر وضعیت سریع: تحویل مشتری و تسویه شد
     */
    public function deliveredAndPaid(): void
    {
        DB::transaction(function () {
            $statusId = OrderStatus::where('name', OrderStatusEnum::DELIVERED_AND_PAID->value)->value('id')
                ?? OrderStatus::first()->id;

            $this->order->update([
                'status_id' => $statusId,
            ]);

            if ($this->order->invoice) {
                $this->order->invoice->update(['status' => 'paid']);
            }

            activity('order')
                ->causedBy(auth('driver')->user())
                ->performedOn($this->order)
                ->log('تحویل به مشتری و تسویه حساب کامل');
        });

        $this->dispatch('refreshOrderList');
        $this->alert('success', "سفارش #{$this->order->id} با موفقیت تحویل و تسویه شد.");
    }

    /**
     * تغییر وضعیت: مراجعه مجدد / لغو با ثبت توضیحات
     */
    public function cancel(): void
    {
        $this->validate();

        DB::transaction(function () {
            $revisitStatusId = OrderStatus::where('name', OrderStatusEnum::REVISITING_DRIVER->value)->value('id')
                ?? OrderStatus::first()->id;

            $this->order->setUpdateDirection(false);
            $this->order->update([
                'status_id'         => $revisitStatusId,
                'time_apply_status' => Carbon::now()->addDay(),
            ]);

            $this->submitReason();

            activity('order')
                ->causedBy(auth('driver')->user())
                ->performedOn($this->order)
                ->withProperties(['reason' => $this->reason])
                ->log("ثبت مراجعه مجدد توسط راننده: {$this->reason}");
        });

        $this->dispatch('closeModal', "cancel-{$this->order->id}");
        $this->dispatch('refreshOrderList');

        $this->alert('info', "سفارش #{$this->order->id} در وضعیت مراجعه مجدد قرار گرفت.");
    }

    private function submitReason(): void
    {
        $comment = new Comment();
        $comment->body = $this->reason;
        $comment->commenter()->associate(auth('driver')->user());
        $this->order->comments()->save($comment);
        $this->reason = '';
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

    private function getLastAdminComment(): ?Comment
    {
        if ($this->order->comments()->exists()) {
            return $this->order->comments()->latest()->first();
        }
        return null;
    }

    public function render()
    {
        return view('livewire.driver.order.card');
    }
}
