<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Events\DriverLocationUpdated;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\DriverLocationLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DriverLocationController extends Controller
{
    /**
     * Update driver's real-time GPS coordinates, speed, battery, and breadcrumb log.
     */
    public function updateLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude'      => 'required|numeric|between:-90,90',
            'longitude'     => 'required|numeric|between:-180,180',
            'speed'         => 'nullable|numeric|min:0',
            'battery_level' => 'nullable|integer|between:0,100',
        ]);

        /** @var Driver|null $driver */
        $driver = auth('driver')->user();

        if (! $driver) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $speed = (float) ($validated['speed'] ?? 0);
        $battery = isset($validated['battery_level']) ? (int) $validated['battery_level'] : null;

        DB::transaction(function () use ($driver, $validated, $speed, $battery) {
            // ۱. به‌روزرسانی آخرین موقعیت راننده
            $driver->location()->updateOrCreate(
                ['driver_id' => $driver->id],
                [
                    'latitude'      => $validated['latitude'],
                    'longitude'     => $validated['longitude'],
                    'speed'         => $speed,
                    'battery_level' => $battery,
                ]
            );

            // ۲. ثبت یک نقطه در تاریخچه خط سیر تردد امروز
            DriverLocationLog::create([
                'driver_id'     => $driver->id,
                'latitude'      => $validated['latitude'],
                'longitude'     => $validated['longitude'],
                'speed'         => $speed,
                'battery_level' => $battery,
                'created_at'    => now(),
            ]);
        });

        event(new DriverLocationUpdated($driver->id, (float) $validated['latitude'], (float) $validated['longitude']));

        return response()->json([
            'success' => true,
            'message' => 'موقعیت و خط سیر با موفقیت ثبت شد.',
        ]);
    }
}
