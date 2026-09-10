<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Events\DriverLocationUpdated;
use App\Models\Driver;
use App\Models\DriverLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DriverLocationController extends Controller
{
    /**
     * Update driver's real-time GPS coordinates.
     */
    public function updateLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude'  => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        /** @var Driver|null $driver */
        $driver = auth('driver')->user();

        if (! $driver) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        /** @var DriverLocation $location */
        $location = $driver->location()->updateOrCreate(
            ['driver_id' => $driver->id],
            [
                'latitude'  => $validated['latitude'],
                'longitude' => $validated['longitude'],
            ]
        );

        // انتشار رویداد برای نمایش زنده روی نقشه ادمین
        event(new DriverLocationUpdated(
            $driver->id,
            (float) $location->latitude,
            (float) $location->longitude
        ));

        return response()->json([
            'success' => true,
            'message' => 'موقعیت مکانی با موفقیت بروزرسانی شد.',
            'lat'     => $location->latitude,
            'lng'     => $location->longitude,
            'time'    => now()->toTimeString(),
        ]);
    }
}
