این پیاده‌سازی گام‌به‌گام و کامل شامل اندپوینت آپلود، اصلاح کنترلر استریم، تست‌های خودکار و اسکریپت دائمی لینوکس ایزابل است.

---

### ۱. به‌روزرسانی روت‌های API
فایل `routes/api.php` را باز کرده و اندپوینت `upload-recording` را به گروه میدلور `VerifyVoipRequest` اضافه کنید:

```php
<?php

declare(strict_types=1);

use App\Http\Controllers\Api\VoipController;
use App\Http\Middleware\VerifyVoipRequest;
use Illuminate\Support\Facades\Route;

Route::middleware([VerifyVoipRequest::class])->prefix('voip')->group(function (): void {
    Route::post('/incoming-call', [VoipController::class, 'handleIncomingCall'])->name('api.voip.incoming');
    Route::post('/hangup', [VoipController::class, 'handleHangup'])->name('api.voip.hangup');
    Route::post('/upload-recording', [VoipController::class, 'uploadRecording'])->name('api.voip.upload-recording');
});
```

---

### ۲. گسترش متد در `CallService`
منطق ذخیره فایل، اعتبارسنجی دیسک و انتساب به رکورد تماس را در لایه سرویس (`app/Services/CallService.php`) قرار می‌دهیم. متد زیر را به کلاس `CallService` اضافه کنید:

```php
    /**
     * Store uploaded recording audio file on local storage and link it to the CallLog.
     *
     * @throws Exception
     */
    public function storeCallRecording(string $uniqueid, \Illuminate\Http\UploadedFile $file): CallLog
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
        if ($callLog->recording_file && \Illuminate\Support\Facades\Storage::disk('local')->exists($callLog->recording_file)) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($callLog->recording_file);
        }

        $callLog->update([
            'recording_file' => $storedPath,
        ]);

        return $callLog;
    }
```

---

### ۳. افزودن متد `uploadRecording` در `VoipController`
فایل `app/Http/Controllers/Api/VoipController.php` را باز کرده و متد زیر را به آن اضافه کنید:

```php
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
```

---

### ۴. بازنویسی کامل `VoipRecordingController`
این کنترلر فایل‌های محلی ذخیره شده را با پشتیبانی از استریم و `Byte-Range` (برای امکان عقب/جلو بردن پلیر در مرورگر) سرو می‌کند. 

محتوای فایل `app/Http/Controllers/VoipRecordingController.php` را به این شکل بازنویسی کنید:

```php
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

        // استفاده از BinaryFileResponse برای پشتیبانی اتوماتیک از Range Requests و Seek در مرورگر
        $response = new BinaryFileResponse($fullPath);
        $response->headers->set('Content-Type', $mimeType);
        $response->setContentDisposition(
            'inline',
            basename($callLog->recording_file)
        );

        return $response;
    }
}
```

---

### ۵. آزمون‌های خودکار Feature Test (تست صفر خطا)
فایل تست زیر را در مسیر `tests/Feature/Voip/VoipRecordingTest.php` ایجاد کنید:

```php
<?php

declare(strict_types=1);

namespace Tests\Feature\Voip;

use App\Models\CallLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VoipRecordingTest extends TestCase
{
    use RefreshDatabase;

    protected string $apiKey = 'test-secret-voip-key-2026';

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.voip.api_key', $this->apiKey);
        Storage::fake('local');
    }

    public function test_unauthorized_request_rejected_on_upload(): void
    {
        $response = $this->postJson(route('api.voip.upload-recording'), [
            'uniqueid' => '1725890000.12',
        ], [
            'X-API-KEY' => 'wrong-key',
        ]);

        $response->assertStatus(401);
    }

    public function test_upload_recording_validates_required_parameters(): void
    {
        $response = $this->postJson(route('api.voip.upload-recording'), [], [
            'X-API-KEY' => $this->apiKey,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['uniqueid', 'recording_file']);
    }

    public function test_recording_file_is_stored_and_linked_to_call_log(): void
    {
        $callLog = CallLog::create([
            'caller_id' => '09121112233',
            'extension' => '101',
            'type'      => 'inbound',
            'uniqueid'  => 'test-unique-123456',
            'duration'  => 45,
        ]);

        $fakeWav = UploadedFile::fake()->create('call_audio.wav', 1024, 'audio/wav');

        $response = $this->postJson(route('api.voip.upload-recording'), [
            'uniqueid'       => $callLog->uniqueid,
            'recording_file' => $fakeWav,
        ], [
            'X-API-KEY' => $this->apiKey,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success'     => true,
                'call_log_id' => $callLog->id,
            ]);

        $callLog->refresh();
        $this->assertNotNull($callLog->recording_file);
        Storage::disk('local')->assertExists($callLog->recording_file);
    }

    public function test_authenticated_user_can_stream_recording(): void
    {
        $user = User::factory()->create();

        $filePath = 'recordings/2026/09/sample_call.wav';
        Storage::disk('local')->put($filePath, 'RIFF....WAVEfmt fake audio content');

        $callLog = CallLog::create([
            'caller_id'      => '09121112233',
            'extension'      => '101',
            'type'           => 'inbound',
            'uniqueid'       => 'stream-test-789',
            'recording_file' => $filePath,
        ]);

        $response = $this->actingAs($user)->get(route('voip.recordings.stream', $callLog));

        $response->assertStatus(200);
        $this->assertTrue(str_contains((string) $response->headers->get('Content-Disposition'), 'inline'));
    }

    public function test_streaming_fails_if_file_not_found_on_disk(): void
    {
        $user = User::factory()->create();

        $callLog = CallLog::create([
            'caller_id'      => '09121112233',
            'extension'      => '101',
            'type'           => 'inbound',
            'uniqueid'       => 'missing-file-test',
            'recording_file' => 'recordings/non_existent.wav',
        ]);

        $response = $this->actingAs($user)->get(route('voip.recordings.stream', $callLog));

        $response->assertStatus(404);
    }
}
```

اجرای تست‌ها در محیط توسعه:
```bash
php artisan test --filter=VoipRecordingTest
```

---

### ۶. اسکریپت جامع و کامل سمت لینوکس ایزابل (Production-Ready)

این اسکریپت به صورت دائم از طریق پروتکل استریسک AMI رویدادها را شنود می‌کند، تماس ورودی را به لاراول می‌فرستد و پس از قطع تماس (`Hangup` و پایان ضبط)، فایل صوتی `.wav` مربوطه را پیدا کرده و به وب‌هوک لاراول آپلود می‌کند.

#### مراحل نصب روی سرور ایزابل (از طریق SSH):

**۱. نصب پکیج‌های پایتون مورد نیاز:**
```bash
yum install python3 python3-pip -y
pip3 install requests "pami>=2.0.0"
```

**۲. ساخت دایرکتوری و اسکریپت:**
```bash
mkdir -p /opt/seraj-voip
nano /opt/seraj-voip/agent.py
```

محتوای کامل فایل `/opt/seraj-voip/agent.py`:
```python
#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Seraj Carpet Cleaning Management System - Issabel PBX Bridge
Pushes incoming ringing events and uploads call recordings to Laravel API.
"""

import os
import sys
import glob
import time
import logging
import requests
from pami.entry_point import ClientImpl

# ================== تنظیمات ==================
LARAVEL_API_URL = "https://yourdomain.com/api/voip"
VOIP_API_KEY    = "d5c81d78-1a21-4aa7-ac42-e1bdbe5a144c" # کلید تنظیم شده در .env لاراول

ASTERISK_HOST   = "127.0.0.1"
ASTERISK_PORT   = 5038
AMI_USER        = "admin"       # نام کاربری در /etc/asterisk/manager.conf
AMI_SECRET      = "your_ami_secret"

MONITOR_BASE_DIR = "/var/spool/asterisk/monitor"
# =============================================

logging.basicConfig(
    level=logging.INFO,
    format='%(asctime)s [%(levelname)s] %(message)s',
    handlers=[
        logging.FileHandler("/var/log/seraj-voip.log"),
        logging.StreamHandler(sys.stdout)
    ]
)

HEADERS = {
    "X-API-KEY": VOIP_API_KEY,
    "Accept": "application/json"
}

# نگهداری مسیر فایل ضبط بر اساس Uniqueid
active_recordings = {}

def find_recording_file(uniqueid):
    """جستجوی فایل ضبط شده بر اساس Uniqueid استریسک در پوشه‌های مانیتور"""
    # جستجو در ساختار پیش‌فرض ایزابل: /var/spool/asterisk/monitor/YYYY/MM/DD/*uniqueid*
    search_pattern = f"{MONITOR_BASE_DIR}/**/*{uniqueid}*.*"
    files = glob.glob(search_pattern, recursive=True)
    
    # فیلتر پسوندهای صوتی معتبر
    valid_audio = [f for f in files if f.endswith(('.wav', '.WAV', '.mp3', '.gsm'))]
    if valid_audio:
        return valid_audio[0]
    return None

def upload_recording_to_laravel(uniqueid, file_path):
    """ارسال فایل صوتی ضبط شده به لاراول از طریق Multipart Form-Data"""
    if not file_path or not os.path.isfile(file_path):
        logging.warning(f"Recording file not found on disk for uniqueid: {uniqueid}")
        return

    upload_url = f"{LARAVEL_API_URL}/upload-recording"
    
    for attempt in range(3):
        try:
            with open(file_path, 'rb') as audio_file:
                files = {
                    'recording_file': (os.path.basename(file_path), audio_file, 'audio/wav')
                }
                data = {'uniqueid': uniqueid}
                
                logging.info(f"Uploading recording for {uniqueid} (Attempt {attempt + 1})...")
                res = requests.post(upload_url, headers=HEADERS, data=data, files=files, timeout=30)
                
                if res.status_code == 200:
                    logging.info(f"✓ Recording successfully uploaded for uniqueid: {uniqueid}")
                    return
                else:
                    logging.error(f"Failed upload ({res.status_code}): {res.text}")
        except Exception as ex:
            logging.error(f"Exception while uploading recording: {ex}")
        time.sleep(2)

def on_varset(event):
    """ثبت نام فایل ضبط استریسک زمانی که متغیر MIXMONITOR_FILENAME تنظیم می‌شود"""
    var_name = event.get_header('Variable')
    if var_name == 'MIXMONITOR_FILENAME':
        uniqueid = event.get_header('Uniqueid')
        filename = event.get_header('Value')
        if uniqueid and filename:
            active_recordings[uniqueid] = filename
            logging.info(f"Detected MixMonitor file for {uniqueid}: {filename}")

def on_new_channel(event):
    """شنود تماس ورودی و ارسال سریع به لاراول جهت باز شدن پاپ‌آپ اپراتور"""
    caller_id = event.get_header('CallerIDNum')
    uniqueid = event.get_header('Uniqueid')
    exten = event.get_header('Exten') or '101'
    context = event.get_header('Context')

    # نادیده گرفتن کانال‌های داخلی، محلی و تماس‌های درون‌سیستمی
    if not caller_id or caller_id.startswith('*') or len(caller_id) < 4:
        return
    if 'from-internal' in (context or ''):
        return

    payload = {
        "caller_id": caller_id,
        "extension": exten,
        "uniqueid": uniqueid,
        "did": event.get_header('ConnectedLineNum') or ""
    }

    try:
        logging.info(f"Incoming call from: {caller_id} (UniqueID: {uniqueid})")
        res = requests.post(f"{LARAVEL_API_URL}/incoming-call", json=payload, headers=HEADERS, timeout=3)
        logging.info(f"Laravel incoming-call response: {res.status_code}")
    except Exception as e:
        logging.error(f"Error notifying incoming call: {e}")

def on_hangup(event):
    """شنود پایان تماس و ارسال آمار و آغاز آپلود ضبط مکالمه"""
    uniqueid = event.get_header('Uniqueid')
    duration = event.get_header('Duration') or 0

    if not uniqueid:
        return

    payload = {
        "uniqueid": uniqueid,
        "duration": int(duration)
    }

    try:
        requests.post(f"{LARAVEL_API_URL}/hangup", json=payload, headers=HEADERS, timeout=5)
    except Exception as e:
        logging.error(f"Error sending hangup notification: {e}")

    # به دلیل زمان‌بر بودن بسته شدن نهایی فایل توسط استریسک، ۲ ثانیه صبر می‌کنیم
    time.sleep(2)

    recorded_path = active_recordings.pop(uniqueid, None)
    if not recorded_path or not os.path.exists(recorded_path):
        recorded_path = find_recording_file(uniqueid)

    if recorded_path:
        upload_recording_to_laravel(uniqueid, recorded_path)

def main():
    while True:
        try:
            logging.info("Connecting to Asterisk AMI...")
            client = ClientImpl({
                'host': ASTERISK_HOST,
                'port': ASTERISK_PORT,
                'username': AMI_USER,
                'secret': AMI_SECRET,
                'connect_timeout': 10,
                'read_timeout': 30
            })
            client.open()

            # ثبت رویدادها
            client.register_event_listener(on_new_channel, lambda e: e.get_name() == 'Newchannel')
            client.register_event_listener(on_varset, lambda e: e.get_name() == 'VarSet')
            client.register_event_listener(on_hangup, lambda e: e.get_name() == 'Hangup')

            logging.info("Connected to AMI. Listening for call events...")
            while True:
                client.process()
                time.sleep(0.01)

        except Exception as e:
            logging.error(f"AMI Connection dropped: {e}. Reconnecting in 5 seconds...")
            time.sleep(5)

if __name__ == '__main__':
    main()
```

**۳. راه‌اندازی به عنوان سرویس خودکار سیستم (`systemd`):**
فایل سرویس را بسازید:
```bash
nano /etc/systemd/system/seraj-voip.service
```

محتوا:
```ini
[Unit]
Description=Seraj Carpet VoIP Forwarder Agent
After=network.target asterisk.service

[Service]
Type=simple
ExecStart=/usr/bin/python3 /opt/seraj-voip/agent.py
Restart=always
RestartSec=5
StandardOutput=syslog
StandardError=syslog
SyslogIdentifier=seraj-voip

[Install]
WantedBy=multi-user.target
```

فعال‌سازی و استارت سرویس:
```bash
chmod +x /opt/seraj-voip/agent.py
systemctl daemon-reload
systemctl enable seraj-voip
systemctl start seraj-voip
systemctl status seraj-voip
```

این تنظیمات سبب می‌شود حتی با خاموش و روشن شدن سرور ایزابل یا تغییر آی‌پی مودم مشتری، اسکریپت بالا آمده، ارتباطات را شنود کند و فایل‌های صوتی بلافاصله روی هاست اشتراکی قرار گیرند.
