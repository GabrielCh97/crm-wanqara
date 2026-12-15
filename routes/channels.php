<?php

use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// Chat de un lead: los mismos que pueden verlo (LeadPolicy).
Broadcast::channel('lead.{lead}', fn (User $user, Lead $lead) => $user->can('view', $lead));

// Bandeja: solo avisa que hubo actividad; el listado se vuelve a pedir filtrado por permisos.
Broadcast::channel('pipeline.{pipeline}', fn (User $user, Pipeline $pipeline) => $user->can('leads.view')
    && Pipeline::visibleTo($user)->whereKey($pipeline->id)->exists());
