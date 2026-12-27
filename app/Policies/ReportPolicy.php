<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

/** Semua anggota boleh membuat laporan sendiri. Yang dibagikan bisa dibuka semua anggota dan diubah manajer. */
class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function create(User $user): bool
    {
        return $user->currentRole() !== null;
    }

    public function view(User $user, Report $report): bool
    {
        return $user->roleIn($report->workspace_id) !== null
            && ($report->is_shared || $report->user_id === $user->getKey());
    }

    public function update(User $user, Report $report): bool
    {
        return $this->view($user, $report)
            && ($report->user_id === $user->getKey() || $user->roleIn($report->workspace_id)->managesAllRecords());
    }

    public function delete(User $user, Report $report): bool
    {
        return $this->update($user, $report);
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
