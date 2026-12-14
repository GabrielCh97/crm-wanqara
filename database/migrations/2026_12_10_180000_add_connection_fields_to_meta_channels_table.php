<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meta_channels', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('name');
            $table->string('phone_number', 32)->nullable()->after('display_name'); // WhatsApp
            $table->string('waba_id')->nullable()->after('phone_number'); // WhatsApp Business Account ID
            $table->string('facebook_page_id')->nullable()->after('waba_id'); // Instagram: linked FB page
            $table->text('access_token')->nullable()->after('facebook_page_id'); // encrypted
        });
    }

    public function down(): void
    {
        Schema::table('meta_channels', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'phone_number', 'waba_id', 'facebook_page_id', 'access_token']);
        });
    }
};
