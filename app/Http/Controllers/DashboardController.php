<?php

namespace App\Http\Controllers;

use App\Messaging\ProviderRegistry;
use App\Models\Channel;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $canIntegrations = collect(ProviderRegistry::channelTypes())->contains(fn (string $type) => $user->can("{$type}.view"));

        return Inertia::render('Dashboard', [
            // Cada cifra solo para quien puede ver el módulo.
            'stats' => [
                'channels' => $canIntegrations ? Channel::count() : null,
                'eventsToday' => $canIntegrations ? WebhookEvent::where('created_at', '>=', today())->count() : null,
                'failedToday' => $canIntegrations ? WebhookEvent::where('created_at', '>=', today())->where('success', false)->count() : null,
                'users' => $user->can('users.view') ? User::count() : null,
            ],
        ]);
    }
}
