<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Las tablas de Meta pasan a ser comunes a todos los proveedores, conservando los datos.
return new class extends Migration
{
    private const EVENT_TYPES = ['verification', 'verification_failed', 'incoming', 'bad_signature', 'processing_error'];

    public function up(): void
    {
        Schema::rename('meta_channels', 'channels');
        Schema::rename('meta_events', 'channel_events');
        Schema::rename('meta_settings', 'provider_settings');

        // Un id solo es único dentro de su canal.
        Schema::table('channel_events', function (Blueprint $table) {
            $table->dropUnique('meta_events_kind_external_id_unique');
            $table->unique(['channel', 'kind', 'external_id']);
        });

        Schema::table('provider_settings', function (Blueprint $table) {
            $table->string('provider', 20)->default('meta')->after('id')->unique();
        });

        Schema::table('webhook_events', function (Blueprint $table) {
            $table->string('provider', 20)->nullable()->after('event_type')->index();
        });

        DB::table('webhook_events')->update(['provider' => 'meta']);
        foreach (self::EVENT_TYPES as $type) {
            DB::table('webhook_events')->where('event_type', "meta_webhook_{$type}")->update(['event_type' => "webhook_{$type}"]);
        }
    }

    public function down(): void
    {
        foreach (self::EVENT_TYPES as $type) {
            DB::table('webhook_events')->where('event_type', "webhook_{$type}")->update(['event_type' => "meta_webhook_{$type}"]);
        }

        Schema::table('webhook_events', function (Blueprint $table) {
            $table->dropIndex(['provider']);
            $table->dropColumn('provider');
        });

        // Las tablas antiguas eran solo de Meta.
        DB::table('provider_settings')->where('provider', '!=', 'meta')->delete();
        DB::table('channel_events')->where('channel', 'tiktok')->delete();
        DB::table('channels')->where('type', 'tiktok')->delete();

        Schema::table('provider_settings', function (Blueprint $table) {
            $table->dropUnique(['provider']);
            $table->dropColumn('provider');
        });

        Schema::table('channel_events', function (Blueprint $table) {
            $table->dropUnique(['channel', 'kind', 'external_id']);
            $table->unique(['kind', 'external_id'], 'meta_events_kind_external_id_unique');
        });

        Schema::rename('provider_settings', 'meta_settings');
        Schema::rename('channel_events', 'meta_events');
        Schema::rename('channels', 'meta_channels');
    }
};
