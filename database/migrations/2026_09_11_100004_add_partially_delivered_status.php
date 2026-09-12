<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('order_statuses')->updateOrInsert(
            ['name' => 'partially_delivered'],
            [
                'label'      => 'تحویل ناقص (دارای کسری)',
                'color'      => 'warning',
                'has_time'   => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        DB::table('order_statuses')->where('name', 'partially_delivered')->delete();
    }
};
