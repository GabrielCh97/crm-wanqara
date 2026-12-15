<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** Un módulo por entrada del menú. Al agregar uno, volver a ejecutar el seeder. */
    public const MODULES = [
        'whatsapp' => 'WhatsApp',
        'messenger' => 'Messenger',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'leads' => 'Leads',
        'pipeline_settings' => 'Configuración de pipelines',
        'users' => 'Usuarios',
        'roles' => 'Roles y Permisos',
    ];

    /** Alcance de "leads.view": sin ninguno, solo los leads asignados al usuario. Gana el más amplio. */
    public const LEAD_SCOPES = [
        'leads.view_pipeline' => 'Todos los leads de sus pipelines',
        'leads.view_all' => 'Todos los leads de todos los pipelines',
    ];

    public const ACTIONS = [
        'view' => 'Ver',
        'create' => 'Crear',
        'edit' => 'Editar',
        'delete' => 'Eliminar',
    ];

    /** Role => permissions given when the role is first created. "admin" passes every check through Gate::before. */
    public const ROLES = [
        'admin' => [],
        'agente' => [],
    ];

    /** Permissions from before per-module actions, and the modules each one covered. */
    private const LEGACY = [
        'users.manage' => ['users', 'roles'],
        'integrations.manage' => ['whatsapp', 'messenger', 'instagram'],
    ];

    /** @return list<string> e.g. "users.view", "whatsapp.delete"; sin módulos incluye también LEAD_SCOPES. */
    public static function permissions(array $modules = []): array
    {
        return collect($modules ?: array_keys(self::MODULES))
            ->crossJoin(array_keys(self::ACTIONS))
            ->map(fn (array $pair) => implode('.', $pair))
            ->merge($modules ? [] : array_keys(self::LEAD_SCOPES))
            ->all();
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::permissions() as $name) {
            Permission::findOrCreate($name);
        }

        foreach (self::ROLES as $name => $permissions) {
            $role = Role::findOrCreate($name);

            // Solo al crear: luego se editan en "Roles y Permisos" y re-sembrar no los borra.
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        }

        $this->migrateLegacyPermissions();

        // Instalaciones existentes: que alguien siga entrando a administración.
        if (User::role('admin')->doesntExist()) {
            User::orderBy('id')->first()?->assignRole('admin');
        }
    }

    /** Roles that had an old "*.manage" permission get every action on the modules it covered, so nobody loses access. */
    private function migrateLegacyPermissions(): void
    {
        foreach (self::LEGACY as $old => $modules) {
            $permission = Permission::where('name', $old)->first();

            if (! $permission) {
                continue;
            }

            foreach ($permission->roles as $role) {
                $role->givePermissionTo(self::permissions($modules));
            }

            $permission->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
