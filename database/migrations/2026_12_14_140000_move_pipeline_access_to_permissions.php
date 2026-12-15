<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

// El acceso a cada pipeline pasa a ser un permiso de Spatie ("pipelines.{id}") que se asigna por rol.
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('pipelines')->pluck('id') as $id) {
            Permission::findOrCreate("pipelines.{$id}");
        }

        Schema::dropIfExists('pipeline_user');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::create('pipeline_user', function (Blueprint $table) {
            $table->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['pipeline_id', 'user_id']);
        });

        Permission::where('name', 'like', 'pipelines.%')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
