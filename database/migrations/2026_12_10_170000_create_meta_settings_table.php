<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Single row; values are encrypted with APP_KEY (rotating APP_KEY makes them unreadable).
        Schema::create('meta_settings', function (Blueprint $table) {
            $table->id();
            $table->text('verify_token')->nullable();
            $table->text('app_secret')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_settings');
    }
};
