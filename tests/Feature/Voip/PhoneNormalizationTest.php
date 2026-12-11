<?php

declare(strict_types=1);

namespace Tests\Feature\Voip;

use App\Models\CallLog;
use App\Models\Customer;
use App\Services\CallService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneNormalizationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('phoneFormatsProvider')]
    public function test_it_normalizes_all_iranian_and_voip_phone_formats(?string $input, ?string $expected): void
    {
        /** @var CallService $service */
        $service = app(CallService::class);

        $this->assertSame($expected, $service->normalizePhoneNumber($input));
    }

    /**
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public static function phoneFormatsProvider(): array
    {
        return [
            'standard mobile'             => ['09191903666', '09191903666'],
            'mobile without leading zero' => ['9191903666', '09191903666'],
            'plus 98 mobile'              => ['+989191903666', '09191903666'],
            '98 mobile without plus'      => ['989191903666', '09191903666'],
            '0098 mobile'                 => ['00989191903666', '09191903666'],
            '098 mobile bug from trunk'   => ['0989106063236', '09106063236'],
            '0 plus 98 trunk prefix'      => ['0+989184014441', '09184014441'],
            'plus 98 with inner zero'     => ['+9809191903666', '09191903666'],
            '0098 with inner zero'        => ['009809191903666', '09191903666'],
            'persian digits with plus 98' => ['+۹۸ ۹۱۹ ۱۹۰ ۳۶۶۶', '09191903666'],
            'tehran landline full'        => ['02122984688', '02122984688'],
            'tehran 8 digits'             => ['22984688', '02122984688'],
            'tehran with 098 trunk'       => ['0982122984688', '02122984688'],
            'provincial 10 digits'        => ['2634567890', '02634567890'],
            'foreign number untouched'    => ['00442071234567', '00442071234567'],
            'internal extension'          => ['900', '900'],
            'empty string'                => ['', null],
            'null value'                  => [null, null],
        ];
    }

    public function test_incoming_calls_with_plus98_or_098_match_existing_customer(): void
    {
        $customer = Customer::create([
            'name'  => 'مشتری تست سراج',
            'phone' => '09191903666',
        ]);

        /** @var CallService $service */
        $service = app(CallService::class);

        $variants = ['+989191903666', '989191903666', '0989191903666', '00989191903666'];

        foreach ($variants as $index => $variant) {
            $log = $service->handleIncomingCall([
                'caller_id' => $variant,
                'extension' => '900',
                'uniqueid'  => 'norm-test-' . $index,
            ]);

            $this->assertSame('09191903666', $log->caller_id);
            $this->assertSame($customer->id, $log->customer_id);
        }
    }

    public function test_command_cleans_legacy_098_records_and_links_customers(): void
    {
        $customer = Customer::create([
            'name'  => 'احمدی فر',
            'phone' => '09106063236',
        ]);

        $dirtyLog = CallLog::create([
            'caller_id' => '0989106063236',
            'extension' => '900',
            'type'      => 'inbound',
            'uniqueid'  => 'legacy-098-log',
            'duration'  => 46,
        ]);

        $this->artisan('voip:normalize-phones')->assertSuccessful();

        $dirtyLog->refresh();
        $this->assertSame('09106063236', $dirtyLog->caller_id);
        $this->assertSame($customer->id, $dirtyLog->customer_id);
    }
}
