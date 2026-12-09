<?php

namespace App\Services;

use App\Events\IncomingCall;
use App\Models\CallLog;
use App\Models\Customer;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CallService
{
    public function normalizePhoneNumber(?string $phone): ?string
    {
        if (blank($phone)) {
            return null;
        }

        // حذف کلیه کاراکترهای غیرعددی (فاصله، خط تیره، پرانتز)
        $normalized = preg_replace('/[^0-9]/', '', (string) $phone);

        if (blank($normalized)) {
            return null;
        }

        // تبدیل پیش‌شماره‌های بین‌المللی ایران
        if (str_starts_with($normalized, '0098')) {
            $normalized = '0' . substr($normalized, 4);
        } elseif (str_starts_with($normalized, '98') && strlen($normalized) > 10) {
            $normalized = '0' . substr($normalized, 2);
        }

        // شماره‌های موبایل ۱۰ رقمی بدون صفر اول (مانند 9123456789 -> 09123456789)
        if (strlen($normalized) === 10 && str_starts_with($normalized, '9')) {
            $normalized = '0' . $normalized;
        }

        // شماره‌های ثابت ۱۰ رقمی که صفر اول ندارند (مانند 2177490525 -> 02177490525)
        if (strlen($normalized) === 10 && str_starts_with($normalized, '21')) {
            $normalized = '0' . $normalized;
        }

        // شماره‌های ثابت شهری ۸ رقمی تهران (مانند 77490525 -> 02177490525)
        if (strlen($normalized) === 8 && ! str_starts_with($normalized, '0')) {
            $normalized = '021' . $normalized;
        }

        return $normalized;
    }

    public function handleIncomingCall(array $data): CallLog
    {
        try {
            $callerId = $this->normalizePhoneNumber($data['caller_id'] ?? null);
            if (!$callerId) {
                throw new Exception('شماره تماس نامعتبر است.');
            }

            $customer = Customer::with(['badges', 'adminComments'])
                ->where('phone', $callerId)
                ->orWhere('phone2', $callerId)
                ->first();

            $uniqueId = $data['uniqueid'] ?? null;

            // استفاده از updateOrCreate برای جلوگیری از ارور Duplicate Entry در رینگ‌گروپ‌ها
            if ($uniqueId) {
                $callLog = CallLog::updateOrCreate(
                    ['uniqueid' => $uniqueId],
                    [
                        'customer_id' => $customer?->id,
                        'caller_id'   => $callerId,
                        'extension'   => $data['extension'] ?? '101',
                        'did'         => $data['did'] ?? null,
                        'type'        => 'inbound',
                    ]
                );
            } else {
                $callLog = CallLog::create([
                    'customer_id' => $customer?->id,
                    'caller_id'   => $callerId,
                    'extension'   => $data['extension'] ?? '101',
                    'did'         => $data['did'] ?? null,
                    'type'        => 'inbound',
                    'duration'    => 0,
                ]);
            }

            $customerUrl = $customer
                ? route('filament.admin.resources.customers.edit', $customer->id)
                : route('filament.admin.resources.orders.create', ['phone' => $callerId]);

            // استخراج نشان‌ها و آخرین هشدار مدیریتی جهت ارسال آنی به پاپ‌آپ
            $customerBadges = [];
            $latestWarning = null;

            if ($customer) {
                $customerBadges = $customer->badges->map(fn ($b) => [
                    'name'  => $b->name,
                    'color' => $b->color,
                    'icon'  => $b->icon,
                ])->toArray();

                $latestWarning = $customer->adminComments->first()?->body;
            }

            $payload = [
                'call_log_id'  => $callLog->id,
                'caller_id'    => $callerId,
                'extension'    => $callLog->extension ?? '101',
                'customer_url' => $customerUrl,
                'uniqueid'     => $callLog->uniqueid,
                'timestamp'    => now()->timestamp,
                'customer'     => $customer ? [
                    'id'             => $customer->id,
                    'name'           => $customer->name ?? 'بدون نام',
                    'phone'          => $customer->phone,
                    'badges'         => $customerBadges,
                    'latest_warning' => $latestWarning,
                ] : null,
            ];

            // ذخیره در کش برای شناسایی خودکار در هاست اشتراکی
            Cache::put('latest_voip_incoming_call', $payload, now()->addSeconds(40));

            try {
                event(new IncomingCall($callLog));
            } catch (\Throwable $e) {
                Log::info('Websocket broadcast skipped: ' . $e->getMessage());
            }

            return $callLog;
        } catch (Exception $e) {
            Log::error('VoIP Call Error: ' . $e->getMessage());
            throw $e;
        }
    }

    public function handleCallHangup(array $data): ?CallLog
    {
        try {
            $uniqueId = $data['uniqueid'] ?? null;
            if (!$uniqueId) {
                return null;
            }

            // پاکسازی تماس از کش
            Cache::forget('latest_voip_incoming_call');

            $callLog = CallLog::where('uniqueid', $uniqueId)->first();
            if ($callLog) {
                $callLog->update([
                    'extension'      => $data['extension'] ?? $callLog->extension,
                    'duration'       => (int) ($data['duration'] ?? 0),
                    'type'           => ((int) ($data['duration'] ?? 0)) > 0 ? 'inbound' : 'missed',
                    'recording_file' => $data['recording_file'] ?? null,
                ]);
            }

            return $callLog;
        } catch (Exception $e) {
            Log::error('VoIP Hangup Error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Store uploaded recording audio file on configured disk (S3 or local) and link it to CallLog.
     *
     * @throws \Exception
     */
    public function storeCallRecording(
        string $uniqueid,
        \Illuminate\Http\UploadedFile $file,
        ?string $callerId = null,
        ?int $duration = null
    ): CallLog {
        if (! $file->isValid()) {
            throw new \Exception('فایل صوتی آپلود شده نامعتبر است: ' . $file->getErrorMessage());
        }

        $diskName = (string) config('services.voip.recording_disk', 'local');
        $disk = \Illuminate\Support\Facades\Storage::disk($diskName);

        $year = now()->format('Y');
        $month = now()->format('m');
        $directory = "recordings/{$year}/{$month}";

        $extension = strtolower($file->getClientOriginalExtension() ?: 'mp3');
        $safeFileName = 'call_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $uniqueid) . '_' . time() . '.' . $extension;

        $storedPath = null;

        try {
            return \Illuminate\Support\Facades\DB::transaction(function () use (
                $disk,
                $diskName,
                $directory,
                $safeFileName,
                $uniqueid,
                $file,
                $callerId,
                $duration,
                &$storedPath
            ): CallLog {
                $callLog = CallLog::where('uniqueid', $uniqueid)->first();

                if (! $callLog) {
                    $normalizedCaller = $this->normalizePhoneNumber($callerId);
                    if (! $normalizedCaller) {
                        throw new \Exception("رکورد تماس با شناسه یکتای {$uniqueid} یافت نشد.");
                    }

                    $customer = Customer::where('phone', $normalizedCaller)
                        ->orWhere('phone2', $normalizedCaller)
                        ->first();

                    $callLog = CallLog::create([
                        'customer_id' => $customer?->id,
                        'caller_id'   => $normalizedCaller,
                        'extension'   => '101',
                        'type'        => ($duration ?? 0) > 0 ? 'inbound' : 'missed',
                        'duration'    => max(0, $duration ?? 0),
                        'uniqueid'    => $uniqueid,
                    ]);
                }

                if ($diskName === 'local' && ! $disk->exists($directory)) {
                    $disk->makeDirectory($directory);
                }

                $storedPath = $disk->putFileAs($directory, $file, $safeFileName, 'private');

                if (! is_string($storedPath) || $storedPath === '') {
                    throw new \Exception("خطا در ذخیره‌سازی فایل صوتی بر روی دیسک [{$diskName}].");
                }

                $oldRecording = $callLog->recording_file;

                $updateData = ['recording_file' => $storedPath];
                if ($callLog->duration === 0 && ($duration ?? 0) > 0) {
                    $updateData['duration'] = $duration;
                    $updateData['type'] = 'inbound';
                }

                $callLog->update($updateData);

                if (is_string($oldRecording) && $oldRecording !== '' && $oldRecording !== $storedPath) {
                    if ($disk->exists($oldRecording)) {
                        $disk->delete($oldRecording);
                    }
                    if ($diskName !== 'local' && \Illuminate\Support\Facades\Storage::disk('local')->exists($oldRecording)) {
                        \Illuminate\Support\Facades\Storage::disk('local')->delete($oldRecording);
                    }
                }

                return $callLog;
            });
        } catch (\Throwable $e) {
            if (is_string($storedPath) && $storedPath !== '' && $disk->exists($storedPath)) {
                $disk->delete($storedPath);
            }

            \Illuminate\Support\Facades\Log::error('VoIP Recording Storage Failed', [
                'disk'     => $diskName,
                'uniqueid' => $uniqueid,
                'error'    => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
