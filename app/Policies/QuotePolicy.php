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
    /** Isi penawaran terkunci setelah dikirim (supaya sama dengan yang dilihat pelanggan) dan selama diskonnya menunggu keputusan. */
    public function update(User $user, Contact|Deal|Quote|Ticket $record): bool
    {
        return $record->status === QuoteStatus::Draft && ! $record->isAwaitingApproval() && $this->view($user, $record);
    }
}
