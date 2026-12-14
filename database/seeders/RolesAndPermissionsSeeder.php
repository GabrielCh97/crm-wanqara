<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** One module per menu entry. Add new ones here and re-run the seeder. */
    public const MODULES = [
        'whatsapp' => 'WhatsApp',
        'messenger' => 'Messenger',
        'instagram' => 'Instagram',
        'users' => 'Usuarios',
        'roles' => 'Roles y Permisos',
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

    /** @return list<string> e.g. "users.view", "whatsapp.delete" */
    public static function permissions(array $modules = []): array
    {
        return collect($modules ?: array_keys(self::MODULES))
            ->crossJoin(array_keys(self::ACTIONS))
            ->map(fn (array $pair) => implode('.', $pair))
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

            // Only on creation: afterwards permissions are edited in "Roles y Permisos" and re-seeding must not wipe them.
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            }
        }

        $this->migrateLegacyPermissions();

        // Existing installs: make sure someone can still reach the admin screens.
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
