<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // افزودن سرعت و باتری به جدول آخرین موقعیت مکانی
        Schema::table('driver_locations', function (Blueprint $table) {
            $table->float('speed')->nullable()->after('longitude'); // کیلومتر بر ساعت
            $table->unsignedTinyInteger('battery_level')->nullable()->after('speed'); // ۰ تا ۱۰۰ درصد
        });

        // جدول تاریخچه خط سیر جهت بازپخش مسیر روزانه
        Schema::create('driver_location_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->decimal('latitude', 14, 12);
            $table->decimal('longitude', 14, 12);
            $table->float('speed')->default(0);
            $table->unsignedTinyInteger('battery_level')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_location_logs');

        Schema::table('driver_locations', function (Blueprint $table) {
            $table->dropColumn(['speed', 'battery_level']);
        });
    }
};
