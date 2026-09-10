<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surveys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('porsline_id')->unique()->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('folder_id')->nullable();
            $table->tinyInteger('language')->default(2); // 1: EN, 2: FA, 3: TR, 4: AR
            $table->string('preview_code')->nullable();
            $table->string('report_code')->nullable();
            $table->string('url_slug')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_stopped')->default(false);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('submitted_responses')->default(0);
            $table->unsignedInteger('question_count')->default(0);
            $table->boolean('is_template')->default(false);
            $table->json('settings')->nullable();
            $table->timestamp('created_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surveys');
    }
};
