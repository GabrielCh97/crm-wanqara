<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('roles/Index', [
            'roles' => Role::with('permissions:id,name')->withCount('users')->orderBy('name')->get()
                ->map(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'permissions' => $role->permissions->pluck('name'),
                    'users_count' => $role->users_count,
                ]),
            // Los permisos viven en el código; la UI los asigna pero no los crea.
            'modules' => RolesAndPermissionsSeeder::MODULES,
            'actions' => RolesAndPermissionsSeeder::ACTIONS,
            'leadScopes' => RolesAndPermissionsSeeder::LEAD_SCOPES,
            // Permiso "pipelines.{id}" => nombre; nacen y mueren con cada pipeline.
            'pipelines' => Pipeline::orderBy('position')->orderBy('id')->get()
                ->mapWithKeys(fn (Pipeline $p) => [$p->permission() => $p->name]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());

        Role::create(['name' => $data['name']])->syncPermissions($this->withView($data['permissions'] ?? []));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol creado.']);

        return to_route('roles.index');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->ensureNotAdmin($role);

        $data = $request->validate($this->rules($role));

        $role->update(['name' => $data['name']]);
        $role->syncPermissions($this->withView($data['permissions'] ?? []));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol actualizado.']);

        return to_route('roles.index');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->ensureNotAdmin($role);

        if ($role->users()->exists()) {
            return back()->withErrors(['role' => 'Este rol tiene usuarios asignados. Cámbialos de rol antes de eliminarlo.']);
        }

        $role->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rol eliminado.']);

        return to_route('roles.index');
    }

    /** "admin" passes every check by name (Gate::before), so renaming or deleting it would lock everyone out. */
    private function ensureNotAdmin(Role $role): void
    {
        abort_if($role->name === 'admin', 403, 'El rol administrador no se puede modificar.');
    }

    /** @return array<string, mixed> */
    private function rules(?Role $ignore = null): array
    {
        return [
            'name' => ['required', 'string', 'max:50', 'not_in:admin', Rule::unique('roles', 'name')->ignore($ignore)],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in([
                ...RolesAndPermissionsSeeder::permissions(),
                ...Pipeline::all()->map(fn (Pipeline $p) => $p->permission()),
            ])],
        ];
    }

    /**
     * Crear, editar o borrar implica "view" en el módulo.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function withView(array $permissions): array
    {
        $views = collect($permissions)
            ->filter(fn (string $p) => isset(RolesAndPermissionsSeeder::MODULES[strtok($p, '.')]))
            ->map(fn (string $p) => strtok($p, '.').'.view');

        return $views->merge($permissions)->unique()->values()->all();
    }
}
