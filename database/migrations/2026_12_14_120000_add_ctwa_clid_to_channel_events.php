<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Id del clic en anuncios Click to WhatsApp, para la Conversions API de Meta.
        Schema::table('channel_events', function (Blueprint $table) {
            $table->string('ctwa_clid')->nullable()->after('ref');
        });
    }

    public function down(): void
    {
        Schema::table('channel_events', function (Blueprint $table) {
            $table->dropColumn('ctwa_clid');
        });
    }
};
