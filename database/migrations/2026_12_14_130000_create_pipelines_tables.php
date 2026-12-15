<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipelines', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // Recibe los leads de canales sin pipeline.
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('color', 20)->default('neutral');
            $table->string('type', 10)->default('open'); // open | won | lost
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // Agentes con acceso al pipeline.
        Schema::create('pipeline_user', function (Blueprint $table) {
            $table->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['pipeline_id', 'user_id']);
        });

        // Un canal alimenta a un solo pipeline.
        Schema::table('channels', function (Blueprint $table) {
            $table->foreignId('pipeline_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            // Sin cascada: al borrar una columna hay que mover antes sus leads.
            $table->foreignId('pipeline_stage_id')->constrained()->restrictOnDelete();
            $table->foreignId('channel_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_id')->nullable(); // id del contacto en el canal
            $table->string('name')->nullable();
            $table->string('phone', 30)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['channel_id', 'sender_id']);
        });

        $this->createDefaultPipeline();
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');

        Schema::table('channels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pipeline_id');
        });

        Schema::dropIfExists('pipeline_user');
        Schema::dropIfExists('pipeline_stages');
        Schema::dropIfExists('pipelines');
    }

    private function createDefaultPipeline(): void
    {
        $now = now();
        $id = DB::table('pipelines')->insertGetId([
            'name' => 'Ventas', 'is_default' => true, 'position' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $stages = [
            ['Nuevo', 'info', 'open'],
            ['Contactado', 'primary', 'open'],
            ['Propuesta', 'warning', 'open'],
            ['Ganado', 'success', 'won'],
            ['Perdido', 'error', 'lost'],
        ];

        DB::table('pipeline_stages')->insert(collect($stages)->map(fn (array $s, int $i) => [
            'pipeline_id' => $id, 'name' => $s[0], 'color' => $s[1], 'type' => $s[2], 'position' => $i,
            'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }
};
