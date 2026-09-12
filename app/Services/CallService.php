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
     * Store uploaded recording audio file on local storage and link it to the CallLog.
     *
     * @throws Exception
     */
    public function storeCallRecording(string $uniqueid, UploadedFile $file): CallLog
    {
        $callLog = CallLog::where('uniqueid', $uniqueid)->first();

        if (! $callLog) {
            throw new Exception("رکورد تماس با شناسه یکتای {$uniqueid} یافت نشد.");
        }

        $year = now()->format('Y');
        $month = now()->format('m');
        $directory = "recordings/{$year}/{$month}";

        $extension = $file->getClientOriginalExtension() ?: 'wav';
        $safeFileName = 'call_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $uniqueid) . '_' . time() . '.' . $extension;

        $storedPath = $file->storeAs($directory, $safeFileName, 'local');

        if (! $storedPath) {
            throw new Exception('خطا در ذخیره‌سازی فایل صوتی بر روی دیسک محلی.');
        }

        // حذف فایل قبلی در صورت وجود (جهت جلوگیری از اشغال فضای دیسک در صورت آپلود مجدد)
        if ($callLog->recording_file && Storage::disk('local')->exists($callLog->recording_file)) {
            Storage::disk('local')->delete($callLog->recording_file);
        }

        $callLog->update([
            'recording_file' => $storedPath,
        ]);

        return $callLog;
    }
}
