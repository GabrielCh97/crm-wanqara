<?php

namespace App\Http\Middleware;

use App\Models\Pipeline;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'roles' => fn () => $request->user()?->getRoleNames() ?? [],
                // Solo para la UI: las rutas siguen protegidas por el middleware.
                'can' => fn () => collect(RolesAndPermissionsSeeder::permissions())
                    ->mapWithKeys(fn (string $permission) => [$permission => (bool) $request->user()?->can($permission)]),
            ],
            // Submenú de Ventas: los pipelines que su rol le deja ver.
            'pipelines' => fn () => $request->user()?->can('leads.view')
                ? Pipeline::visibleTo($request->user())->orderBy('position')->orderBy('id')->get(['id', 'name'])
                : [],
        ];
    }
}
