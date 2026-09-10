<?php

namespace MehrdadDindar\FilamentPorsline\Listeners;

use App\Enums\OrderStatus;
use App\Events\OrderLogCreated;
use App\Models\Order;
use App\Jobs\SendSmsJob;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use MehrdadDindar\FilamentPorsline\Models\Survey;
use MehrdadDindar\FilamentPorsline\Services\PorslineService;
use Illuminate\Support\Facades\Log;

class SendSurveySmsAfterDelivery implements ShouldQueue
{
    public function handle(OrderLogCreated $event): void
    {
        $order = $event->activity?->subject;

        if (!$order instanceof Order) {
            return;
        }

        // فقط در وضعیت تحویل و تسویه شده
        $statusName = $order->status?->name ?? '';
        if ($statusName !== OrderStatus::DELIVERED_AND_PAID->value && $statusName !== 'delivered_and_paid') {
            return;
        }

        if (!config('filament-porsline.sms.enabled', true)) {
            return;
        }

        $porslineService = app(PorslineService::class);
        if (!$porslineService->isConfigured()) {
            return;
        }

        try {
            // دریافت اولین پرسشنامه فعال
            $survey = Survey::active()->notStopped()->first();
            if (!$survey) {
                // اگر پرسشنامه‌ای در دیتابیس نبود، همگام‌سازی از سرور پرسلاین
                $surveys = $porslineService->getAllSurveys();
                if (!empty($surveys)) {
                    $first = $surveys[0];
                    $survey = Survey::updateOrCreate(
                        ['porsline_id' => $first['id']],
                        [
                            'name'                => $first['name'],
                            'folder_id'           => $first['folder_id'] ?? null,
                            'language'            => $first['language'] ?? 2,
                            'preview_code'        => $first['preview_code'],
                            'report_code'         => $first['report_code'] ?? null,
                            'url_slug'            => $first['url_slug'] ?? null,
                            'active'              => $first['active'] ?? true,
                            'is_stopped'          => $first['is_stopped'] ?? false,
                            'views'               => $first['views'] ?? 0,
                            'submitted_responses' => $first['submitted_responses'] ?? 0,
                            'question_count'      => $first['question_count'] ?? 0,
                        ]
                    );
                }
            }

            if (!$survey || !$order->customer?->phone) {
                return;
            }

            // تولید لینک منحصربه‌فرد با متغیرهای پنهان مطابق مستندات پرسلاین
            $uniqueLink = $porslineService->generateUniqueSurveyLink(
                $survey->porsline_id,
                [
                    'order_id'      => $order->id,
                    'customer_name' => $order->customer->name ?? 'مشتری گرامی',
                    'phone'         => $order->customer->phone,
                ],
                isUnique: true
            );

            $surveyUrl = $uniqueLink ?: $survey->public_url;

            // ارسال پیامک با تاخیر تعیین شده در تنظیمات
            $delayDays = config('filament-porsline.sms.delay_days', 1);
            $patternCode = config('filament-porsline.sms.pattern_code');

            if ($patternCode) {
                SendSmsJob::dispatch(
                    $order->customer->phone,
                    (int) $patternCode,
                    [
                        $order->customer->name ?? 'مشتری گرامی',
                        $order->id,
                        $surveyUrl
                    ]
                )->delay(Carbon::now()->addDays($delayDays));
            }
        } catch (\Throwable $e) {
            Log::error('Porsline Delivery Listener Error: ' . $e->getMessage());
        }
    }
}
