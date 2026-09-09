<?php

use App\Http\Controllers\Api\VoipController;
use App\Http\Middleware\VerifyVoipRequest;
use App\Services\CallService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware([VerifyVoipRequest::class])->prefix('voip')->group(function (): void {
    Route::post('/incoming-call', [VoipController::class, 'handleIncomingCall'])->name('api.voip.incoming');
    Route::post('/hangup', [VoipController::class, 'handleHangup'])->name('api.voip.hangup');
    Route::post('/upload-recording', [VoipController::class, 'uploadRecording'])->name('api.voip.upload-recording');
});

// اندپوینت تست سریع Pusher
Route::post('/voip/test-pusher', function (Request $request, CallService $callService) {
    $callerId = $request->input('caller_id', '09121234567');
    $extension = $request->input('extension', '101');

    $callLog = $callService->handleIncomingCall([
        'caller_id' => $callerId,
        'extension' => $extension,
        'uniqueid'  =>  uniqid('postman-test-', true),
    ]);

    return response()->json([
        'success' => true,
        'message' => 'پیام تماس تستی با موفقیت به Pusher و پنل ارسال شد.',
        'call_log_id' => $callLog->id,
        'channel' => 'voip-calls',
        'event' => 'incoming.call',
    ]);
});
