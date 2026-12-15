<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Origen de la conversación cuando viene de un anuncio o enlace.
        Schema::table('channel_events', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->after('status');
            $table->string('ad_id')->nullable()->index()->after('source');
            $table->string('ref')->nullable()->after('ad_id');
        });
    }

    public function down(): void
    {
        Schema::table('channel_events', function (Blueprint $table) {
            $table->dropIndex(['ad_id']);
            $table->dropColumn(['source', 'ad_id', 'ref']);
        });
    }
};
