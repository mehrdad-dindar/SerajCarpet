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
        Config::set('services.voip.recording_disk', 'local');
        Storage::fake('local');
        Storage::fake('s3');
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

    public function test_compressed_mp3_recording_is_uploaded_to_s3_disk(): void
    {
        Config::set('services.voip.recording_disk', 's3');
        Storage::fake('s3');

        $callLog = CallLog::create([
            'caller_id' => '09121112233',
            'extension' => '101',
            'type'      => 'inbound',
            'uniqueid'  => 's3-mp3-unique-1001',
            'duration'  => 120,
        ]);

        $fakeMp3 = UploadedFile::fake()->create('call_compressed.mp3', 220, 'audio/mpeg');

        $response = $this->postJson(route('api.voip.upload-recording'), [
            'uniqueid'       => $callLog->uniqueid,
            'recording_file' => $fakeMp3,
        ], [
            'X-API-KEY' => $this->apiKey,
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $callLog->refresh();
        $this->assertNotNull($callLog->recording_file);
        $this->assertStringEndsWith('.mp3', (string) $callLog->recording_file);
        Storage::disk('s3')->assertExists((string) $callLog->recording_file);
        Storage::disk('local')->assertMissing((string) $callLog->recording_file);
    }

    public function test_streaming_redirects_to_s3_temporary_signed_url(): void
    {
        Config::set('services.voip.recording_disk', 's3');
        $user = User::factory()->create();
        $path = 'recordings/2026/12/call_s3_test.mp3';

        Storage::disk('s3')->put($path, 'fake-mp3-content');
        Storage::disk('s3')->buildTemporaryUrlsUsing(
            function (string $filePath, \DateTimeInterface $expiration, array $options): string {
                return 'https://s3.example.ir/seraj-voip-recordings/' . $filePath . '?X-Amz-Signature=abc';
            }
        );

        $callLog = CallLog::create([
            'caller_id'      => '09121112233',
            'extension'      => '101',
            'type'           => 'inbound',
            'uniqueid'       => 's3-stream-redirect-2002',
            'recording_file' => $path,
        ]);

        $response = $this->actingAs($user)->get(route('voip.recordings.stream', $callLog));

        $response->assertRedirect();
        $this->assertStringContainsString('X-Amz-Signature=abc', (string) $response->headers->get('Location'));
    }

    public function test_streaming_falls_back_to_legacy_local_file_even_when_s3_is_active(): void
    {
        Config::set('services.voip.recording_disk', 's3');
        Storage::fake('s3');
        $user = User::factory()->create();

        $legacyPath = 'recordings/2026/09/legacy_local_call.wav';
        Storage::disk('local')->put($legacyPath, 'RIFF....WAVEfmt legacy audio');

        $callLog = CallLog::create([
            'caller_id'      => '09121112233',
            'extension'      => '101',
            'type'           => 'inbound',
            'uniqueid'       => 'legacy-local-3003',
            'recording_file' => $legacyPath,
        ]);

        $response = $this->actingAs($user)->get(route('voip.recordings.stream', $callLog));

        $response->assertStatus(200);
        $this->assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'));
    }
}
