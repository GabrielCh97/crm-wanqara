<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Conversación por contacto (canal + sender_id), no por lead: el historial sigue si el lead se cierra.
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->string('contact_id'); // sender_id del cliente en ese canal
            $table->string('direction', 3); // in | out
            $table->string('type', 20); // text | image | video | audio | document | sticker | location | unsupported
            $table->text('body')->nullable();
            $table->string('media_path')->nullable(); // disco local, carpeta messages/
            $table->string('media_mime', 100)->nullable();
            $table->string('media_name')->nullable();
            $table->string('external_id')->nullable(); // wamid | mid
            $table->string('status', 20)->nullable(); // pending | sent | delivered | read | failed
            $table->text('error')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // agente que envió
            $table->timestamps();
            $table->index(['channel_id', 'contact_id', 'id']);
            $table->index('external_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
