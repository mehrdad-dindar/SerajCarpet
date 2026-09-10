<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VoipController extends Controller
{
    public function __construct(protected CallService $callService) {}

    public function handleIncomingCall(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'caller_id' => 'required|string|max:30',
            'extension' => 'nullable|string|max:10',
            'did'       => 'nullable|string|max:30',
            'uniqueid'  => 'nullable|string|max:60',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $callLog = $this->callService->handleIncomingCall($validator->validated());

        return response()->json([
            'success' => true,
            'message' => 'Incoming call received.',
            'call_id' => $callLog->id,
        ]);
    }

    public function handleHangup(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'uniqueid'       => 'required|string|max:60',
            'duration'       => 'nullable|numeric',
            'recording_file' => 'nullable|string|max:255',
            'caller_id'      => 'nullable|string|max:30',
            'extension'      => 'nullable|string|max:10',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $callLog = $this->callService->handleCallHangup($validator->validated());

        return response()->json([
            'success' => true,
            'message' => 'Hangup logged.',
            'call_id' => $callLog?->id,
        ]);
    }

    public function uploadRecording(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'uniqueid'       => 'required|string|max:60|exists:call_logs,uniqueid',
            'recording_file' => 'required|file|mimes:wav,mp3,ogg,gsm|max:51200', // حداکثر ۵۰ مگابایت
        ], [
            'uniqueid.required'       => 'ارسال شناسه تماس (uniqueid) الزامی است.',
            'uniqueid.exists'         => 'تماسی با این شناسه در سیستم ثبت نشده است.',
            'recording_file.required' => 'فایل صوتی ارسال نشده است.',
            'recording_file.mimes'    => 'فرمت فایل ارسالی معتبر نیست (فقط wav, mp3, ogg, gsm).',
            'recording_file.max'      => 'حجم فایل بیش از حد مجاز است.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            /** @var \Illuminate\Http\UploadedFile $uploadedFile */
            $uploadedFile = $request->file('recording_file');
            $callLog = $this->callService->storeCallRecording(
                (string) $request->input('uniqueid'),
                $uploadedFile
            );

            return response()->json([
                'success'     => true,
                'message'     => 'فایل ضبط مکالمه با موفقیت ذخیره شد.',
                'call_log_id' => $callLog->id,
                'file_path'   => $callLog->recording_file,
            ], 200);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Recording Upload Error: ' . $e->getMessage(), [
                'uniqueid' => $request->input('uniqueid'),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
