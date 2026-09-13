<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\DriverLocationLog;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;

class ShowDriverLocations extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-map';
    protected static ?string $activeNavigationIcon = 'heroicon-s-map';
    protected static ?string $navigationGroup = 'Management';
    protected static ?string $navigationLabel = 'موقعیت و خط سیر ناوگان';
    protected static ?string $title = 'پایش زنده موقعیت و ردیابی خط سیر رانندگان';
    protected static ?int $navigationSort = 6;

    protected static string $view = 'filament.pages.show-driver-locations';

    // فیلتر انتخاب راننده خاص جهت رسم خط سیر تردد امروز
    public ?int $selectedDriverId = null;

    public function getActiveDriversProperty()
    {
        return Driver::with('location')->where('status', '!=', 'offline')->get();
    }

    /**
     * واکشی نقاط خط سیر راننده انتخابی در طول روز جاری
     */
    public function getDriverTrailProperty(): array
    {
        if (! $this->selectedDriverId) {
            return [];
        }

        return DriverLocationLog::query()
            ->where('driver_id', $this->selectedDriverId)
            ->whereDate('created_at', Carbon::today())
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(fn ($log) => [
                'lat'     => (float) $log->latitude,
                'lng'     => (float) $log->longitude,
                'speed'   => (float) $log->speed,
                'battery' => $log->battery_level,
                'time'    => verta($log->created_at)->format('H:i:s'),
            ])
            ->toArray();
    }
}
