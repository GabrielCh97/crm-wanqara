<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
            // Permissions live in code (each one guards routes), so the UI assigns them but never invents them.
            'modules' => RolesAndPermissionsSeeder::MODULES,
            'actions' => RolesAndPermissionsSeeder::ACTIONS,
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
            return back()->withErrors(['role' => 'Este rol tiene usuarios asignados. CÃ¡mbialos de rol antes de eliminarlo.']);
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
            'permissions.*' => [Rule::in(RolesAndPermissionsSeeder::permissions())],
        ];
    }

    /**
     * Creating, editing or deleting in a module is useless without seeing it, so those imply "view".
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function withView(array $permissions): array
    {
        $views = collect($permissions)->map(fn (string $p) => strtok($p, '.').'.view');

        return $views->merge($permissions)->unique()->values()->all();
    }
}
