<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // عنوان بج، مثلا: مشتری خوش‌حساب، VIP، بدقلق
            $table->string('slug')->unique(); // شناسه یکتا برای ارجاعات کد
            $table->string('color')->default('primary'); // رنگ سازگار با پالت فیلامنت (danger, warning, success, etc.)
            $table->string('icon')->nullable(); // نام آیکون Heroicon
            $table->text('description')->nullable(); // راهنما یا توضیحات داخلی
            $table->boolean('is_visible_to_driver')->default(true); // آیا راننده مجاز به دیدن این بج است؟
            $table->timestamps();
        });

        Schema::create('badge_customer', function (Blueprint $table) {
            $table->id();
            $table->foreignId('badge_id')->constrained('badges')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['badge_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('badge_customer');
        Schema::dropIfExists('badges');
    }
};
