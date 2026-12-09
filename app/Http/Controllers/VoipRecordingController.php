<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CallLog;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class VoipRecordingController extends Controller
{
    /**
     * Stream locally stored audio or redirect securely to S3 temporary signed URL.
     */
    public function stream(Request $request, CallLog $callLog): Response
    {
        if (blank($callLog->recording_file)) {
            abort(404, 'فایل ضبط شده‌ای برای این تماس ثبت نشده است.');
        }

        $path = $callLog->recording_file;

        // ۱. پشتیبانی از فایل‌های قدیمی باقی‌مانده روی دیسک محلی هاست
        $localDisk = Storage::disk('local');
        if ($localDisk->exists($path)) {
            $fullPath = $localDisk->path($path);
            $mimeType = $localDisk->mimeType($path) ?: $this->guessAudioMimeType($path);

            $response = new BinaryFileResponse($fullPath);
            $response->headers->set('Content-Type', $mimeType);
            $response->setContentDisposition('inline', basename($path));

            return $response;
        }

        // ۲. پخش فایل از فضای ابری S3 (یا دیسک پیکربندی شده)
        $targetDiskName = (string) config('services.voip.recording_disk', 'local');
        if ($targetDiskName === 'local') {
            abort(404, 'فایل فیزیکی مکالمه یافت نشد.');
        }

        $remoteDisk = Storage::disk($targetDiskName);
        if (! $remoteDisk->exists($path)) {
            abort(404, 'فایل صوتی مکالمه در فضای ابری یافت نشد.');
        }

        if ($remoteDisk instanceof FilesystemAdapter && $remoteDisk->providesTemporaryUrls()) {
            $signedUrl = $remoteDisk->temporaryUrl(
                $path,
                now()->addMinutes(15),
                [
                    'ResponseContentType'        => $this->guessAudioMimeType($path),
                    'ResponseContentDisposition' => 'inline; filename="' . basename($path) . '"',
                ]
            );

            return redirect()->away($signedUrl);
        }

        return $remoteDisk->response($path, basename($path), [
            'Content-Type'        => $this->guessAudioMimeType($path),
            'Content-Disposition' => 'inline',
        ]);
    }

    private function guessAudioMimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'mp3'   => 'audio/mpeg',
            'ogg'   => 'audio/ogg',
            'gsm'   => 'audio/gsm',
            default => 'audio/wav',
        };
    }
}
