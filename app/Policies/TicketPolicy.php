<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Ticket;
use App\Models\User;

class TicketPolicy extends OwnedRecordPolicy
{
    /** Tiket sering ditangani orang lain, jadi penanggung jawab kontaknya juga boleh membuka dan mengubahnya. */
    public function view(User $user, Contact|Deal|Invoice|Quote|Ticket $record): bool
    {
        return parent::view($user, $record)
            || ($user->roleIn($record->workspace_id) !== null && $record->contact->owner_id === $user->getKey());
    }
}
