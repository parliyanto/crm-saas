<?php

namespace App\Policies;

use App\Enums\InvoiceStatus;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\Ticket;
use App\Models\User;

class InvoicePolicy extends OwnedRecordPolicy
{
    /** Isi tagihan terkunci setelah dikirim, supaya sama dengan yang dilihat pelanggan. */
    public function update(User $user, Contact|Deal|Invoice|Quote|Ticket $record): bool
    {
        return $record->status === InvoiceStatus::Draft && $this->view($user, $record);
    }

    /** Tagihan yang sudah dikirim harus dibatalkan dulu, supaya tidak hilang begitu saja dari hitungan. */
    public function delete(User $user, Contact|Deal|Invoice|Quote|Ticket $record): bool
    {
        return in_array($record->status, [InvoiceStatus::Draft, InvoiceStatus::Cancelled], true) && parent::delete($user, $record);
    }

    public function recordPayment(User $user, Invoice $invoice): bool
    {
        return $invoice->status->isOpen() && ! $invoice->trashed() && $this->view($user, $invoice);
    }

    /** Uang yang sudah dicatat hanya dihapus manajer dan admin. */
    public function removePayment(User $user, Invoice $invoice): bool
    {
        return ! $invoice->trashed() && (bool) $user->roleIn($invoice->workspace_id)?->managesAllRecords();
    }
}
