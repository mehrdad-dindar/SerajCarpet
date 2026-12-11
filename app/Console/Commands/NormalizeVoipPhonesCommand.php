<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\CallLog;
use App\Models\Customer;
use App\Services\CallService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NormalizeVoipPhonesCommand extends Command
{
    protected $signature = 'voip:normalize-phones {--dry-run : نمایش تغییرات بدون اعمال در دیتابیس}';

    protected $description = 'پاکسازی و استانداردسازی شماره‌های تماس ثبت‌شده با فرمت +98 یا 098 در مشتریان و گزارشات تماس';

    public function handle(CallService $callService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $updatedCustomers = 0;
        $updatedLogs = 0;

        DB::transaction(function () use ($callService, $dryRun, &$updatedCustomers, &$updatedLogs): void {
            Customer::query()->chunkById(200, function ($customers) use ($callService, $dryRun, &$updatedCustomers): void {
                foreach ($customers as $customer) {
                    $dirty = false;
                    $newPhone = $callService->normalizePhoneNumber($customer->phone);
                    $newPhone2 = $callService->normalizePhoneNumber($customer->phone2);

                    if ($newPhone && $newPhone !== $customer->phone) {
                        $duplicateExists = Customer::where('phone', $newPhone)
                            ->where('id', '!=', $customer->id)
                            ->exists();

                        if (! $duplicateExists) {
                            $customer->phone = $newPhone;
                            $dirty = true;
                        }
                    }

                    if ($newPhone2 && $newPhone2 !== $customer->phone2) {
                        $customer->phone2 = $newPhone2;
                        $dirty = true;
                    }

                    if ($dirty) {
                        $updatedCustomers++;
                        if (! $dryRun) {
                            $customer->saveQuietly();
                        }
                    }
                }
            });

            CallLog::query()->chunkById(200, function ($logs) use ($callService, $dryRun, &$updatedLogs): void {
                foreach ($logs as $log) {
                    $normalized = $callService->normalizePhoneNumber($log->caller_id);
                    $matchedCustomer = $normalized ? $callService->findCustomerByPhone($normalized) : null;

                    $needsPhoneFix = $normalized && $normalized !== $log->caller_id;
                    $needsCustomerLink = $matchedCustomer && $log->customer_id !== $matchedCustomer->id;

                    if ($needsPhoneFix || $needsCustomerLink) {
                        $updatedLogs++;
                        if (! $dryRun) {
                            $log->update([
                                'caller_id'   => $normalized ?? $log->caller_id,
                                'customer_id' => $matchedCustomer?->id ?? $log->customer_id,
                            ]);
                        }
                    }
                }
            });
        });

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefix}تعداد مشتریان اصلاح‌شده: {$updatedCustomers}");
        $this->info("{$prefix}تعداد گزارش تماس‌های اصلاح‌شده: {$updatedLogs}");

        return self::SUCCESS;
    }
}
