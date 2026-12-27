<?php

namespace App\Policies;

use App\Enums\QuoteStatus;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Quote;
use App\Models\Ticket;
use App\Models\User;

class QuotePolicy extends OwnedRecordPolicy
{
    /** Isi penawaran terkunci setelah dikirim, supaya sama dengan yang dilihat pelanggan. */
    public function update(User $user, Contact|Deal|Quote|Ticket $record): bool
    {
        return $record->status === QuoteStatus::Draft && $this->view($user, $record);
    }
}
