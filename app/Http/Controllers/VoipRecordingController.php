<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CallLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class VoipRecordingController extends Controller
{
    /**
     * Stream or download locally stored recorded call audio file safely.
     */
    public function stream(Request $request, CallLog $callLog): Response
    {
        if (blank($callLog->recording_file)) {
            abort(404, 'فایل ضبط شده‌ای برای این تماس ثبت نشده است.');
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($callLog->recording_file)) {
            abort(404, 'فایل فیزیکی مکالمه بر روی هاست یافت نشد.');
        }

        $fullPath = $disk->path($callLog->recording_file);
        $mimeType = $disk->mimeType($callLog->recording_file) ?: 'audio/wav';

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        $response = new BinaryFileResponse($fullPath);
        $response->headers->set('Content-Type', $mimeType);
        $response->setContentDisposition(
            $disposition,
            basename($callLog->recording_file)
        );

        return $response;
    }
}
