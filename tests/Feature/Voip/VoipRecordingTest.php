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
