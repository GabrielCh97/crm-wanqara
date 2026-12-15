<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;

// Editar o eliminar un lead exige el permiso y poder verlo, esté asignado a quien esté.
class LeadPolicy
{
    public function view(User $user, Lead $lead): bool
    {
        return $this->sees($user, $lead);
    }

    public function update(User $user, Lead $lead): bool
    {
        return $user->can('leads.edit') && $this->sees($user, $lead);
    }

    public function delete(User $user, Lead $lead): bool
    {
        return $user->can('leads.delete') && $this->sees($user, $lead);
    }

    private function sees(User $user, Lead $lead): bool
    {
        return Lead::visibleTo($user)->whereKey($lead->id)->exists();
    }
}
