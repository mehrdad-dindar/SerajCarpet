<?php

namespace MehrdadDindar\FilamentPorsline\Services;

use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PorslineService
{
    protected string $baseUrl;
    protected ?string $apiKey;
    protected int $timeout;
    public ?string $lastError = null;

    public function __construct()
    {
        // نرمال‌سازی آدرس پایه (حذف /api از انتها در صورت وجود)
        $rawUrl = config('filament-porsline.api.base_url')
            ?? config('filament-survey-notifier.porsline.base_url')
            ?? 'https://survey.porsline.ir';

        $this->baseUrl = preg_replace('/\/api\/?$/', '', rtrim($rawUrl, '/'));

        // دریافت کلید از کانفیگ‌ها یا .env
        $this->apiKey = config('filament-porsline.api.api_key')
            ?? config('filament-survey-notifier.porsline.api_key')
            ?? env('PORSLINE_API_KEY');

        $this->timeout = config('filament-porsline.api.timeout', 30);
    }

    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }

    /**
     * ارسال درخواست با ساختار استاندارد OpenAPI پرسلاین
     */
    public function request(string $method, string $endpoint, array $data = []): ?Response
    {
        if (!$this->isConfigured()) {
            $this->lastError = 'کلید API پرسلاین در فایل .env یا کانفیگ تنظیم نشده است.';
            Log::error($this->lastError);
            return null;
        }

        // ساخت آدرس استاندارد (همیشه یک /api خواهد داشت)
        $cleanEndpoint = '/' . ltrim($endpoint, '/');
        if (!str_starts_with($cleanEndpoint, '/api/')) {
            $cleanEndpoint = '/api' . $cleanEndpoint;
        }

        $url = $this->baseUrl . $cleanEndpoint;

        try {
            $response = Http::withHeaders([
                'Authorization' => 'API-Key ' . trim($this->apiKey),
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
            ])->timeout($this->timeout)->$method($url, $data);

            if ($response->successful()) {
                $this->lastError = null;
                return $response;
            }

            $this->lastError = "خطای [{$response->status()}] در فراخوانی {$url}: " . $response->body();
            Log::error($this->lastError);
            return null;
        } catch (Exception $e) {
            $this->lastError = "خطای اتصال به پرسلاین ({$url}): " . $e->getMessage();
            Log::error($this->lastError);
            return null;
        }
    }

    /**
     * دریافت لیست پوشه‌ها و پرسشنامه‌ها (GET /api/folders/)
     */
    public function getFolders(): array
    {
        $response = $this->request('get', '/api/folders/');
        return $response ? $response->json() : [];
    }

    /**
     * استخراج تمام پرسشنامه‌ها از داخل پوشه‌ها
     */
    public function getSurveys(): array
    {
        return $this->getAllSurveys();
    }

    public function getAllSurveys(): array
    {
        $folders = $this->getFolders();
        $surveys = [];

        if (is_array($folders)) {
            foreach ($folders as $folder) {
                if (!empty($folder['surveys']) && is_array($folder['surveys'])) {
                    foreach ($folder['surveys'] as $survey) {
                        $survey['folder_name'] = $folder['name'] ?? 'بدون پوشه';
                        $surveys[] = $survey;
                    }
                }
            }
        }

        return $surveys;
    }

    /**
     * دریافت جزئیات یک پرسشنامه (GET /api/v2/surveys/{survey_id}/)
     */
    public function getSurveyDetails(int $surveyId): ?array
    {
        $response = $this->request('get', "/api/v2/surveys/{$surveyId}/");
        return $response ? $response->json() : null;
    }

    /**
     * تولید لینک اختصاصی و رمزنگاری‌شده برای مشتری (POST /api/surveys/{survey_id}/variables/hashes/)
     */
    public function generateUniqueSurveyLink(int $surveyId, array $customerData, bool $isUnique = true, ?string $expirationDateTime = null): ?string
    {
        $payloadData = [
            'is_unique' => $isUnique,
        ];

        if ($expirationDateTime) {
            $payloadData['expiration_date_time'] = $expirationDateTime;
        }

        foreach ($customerData as $key => $value) {
            $payloadData[$key] = (string) $value;
        }

        $response = $this->request('post', "/api/surveys/{$surveyId}/variables/hashes/", [
            'values' => [$payloadData]
        ]);

        if ($response && isset($response->json()['urls'][0])) {
            return $response->json()['urls'][0];
        }

        return null;
    }
}
