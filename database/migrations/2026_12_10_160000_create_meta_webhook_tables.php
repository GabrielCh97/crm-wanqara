<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Raw audit log of every webhook hit (and processing failures).
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 64)->index();
            $table->string('source_ip', 45)->nullable();
            $table->string('http_method', 10)->nullable();
            $table->string('request_path')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->boolean('success')->default(false);
            $table->text('error_message')->nullable();
            $table->boolean('processed')->default(false)->index();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        // WhatsApp numbers, Facebook pages and Instagram accounts that send us webhooks.
        Schema::create('meta_channels', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20); // whatsapp | messenger | instagram
            $table->string('external_id'); // phone_number_id | page_id | instagram account id
            $table->string('name')->nullable();
            $table->boolean('webhook_verified')->default(false);
            $table->timestamps();
            $table->unique(['type', 'external_id']);
        });

        // One row per message / comment / message status, deduplicated by Meta's id.
        Schema::create('meta_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20); // whatsapp | messenger | instagram
            $table->string('kind', 20); // message | status | comment
            $table->string('external_id'); // wamid | mid | comment_id (for status: the wamid it refers to)
            $table->string('account_id')->nullable(); // phone_number_id | page_id | ig id
            $table->string('sender_id')->nullable();
            $table->string('status', 20)->nullable(); // sent | delivered | read | failed
            $table->json('payload');
            $table->timestamps();
            $table->unique(['kind', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_events');
        Schema::dropIfExists('meta_channels');
        Schema::dropIfExists('webhook_events');
    }
};
