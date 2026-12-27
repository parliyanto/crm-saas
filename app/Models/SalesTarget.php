<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Target nilai deal menang satu orang dalam satu bulan. Tanpa baris berarti tanpa target. */
class SalesTarget extends Model
{
    use BelongsToWorkspace;

    protected $fillable = ['user_id', 'month', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    protected function workspaceReferences(): array
    {
        return ['user_id' => 'memberships'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param list<string> $months contoh: ["2026-12"] */
    public static function set(int $userId, array $months, int $amount): void
    {
        foreach ($months as $month) {
            $amount > 0
                ? self::updateOrCreate(['user_id' => $userId, 'month' => $month], ['amount' => $amount])
                : self::where('user_id', $userId)->where('month', $month)->delete();
        }
    }
}
