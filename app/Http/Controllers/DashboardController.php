<?php

namespace App\Http\Controllers;

use App\Models\MetaChannel;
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
        $canIntegrations = $user->can('whatsapp.view') || $user->can('messenger.view') || $user->can('instagram.view');

        return Inertia::render('Dashboard', [
            // Only real numbers, and only to people allowed to see the module behind them.
            'stats' => [
                'channels' => $canIntegrations ? MetaChannel::count() : null,
                'eventsToday' => $canIntegrations ? WebhookEvent::where('created_at', '>=', today())->count() : null,
                'failedToday' => $canIntegrations ? WebhookEvent::where('created_at', '>=', today())->where('success', false)->count() : null,
                'users' => $user->can('users.view') ? User::count() : null,
            ],
        ]);
    }
}
