<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\WhatsApp\DemoGraph;
use App\Support\WhatsApp\Graph;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Sambungan ke WhatsApp Cloud API milik satu perusahaan, memakai app Meta mereka sendiri. */
class WhatsAppConnection extends Model
{
    use BelongsToWorkspace;

    public const DEMO = 'demo';

    protected $table = 'whatsapp_connections';

    protected $fillable = [
        'phone_number_id', 'business_account_id', 'access_token', 'app_secret', 'display_phone', 'verified_name', 'token_error',
    ];

    protected $hidden = ['access_token', 'app_secret', 'webhook_token', 'verify_token'];

    protected $attributes = ['verified_at' => null, 'received_at' => null, 'rejected_at' => null, 'token_error' => null];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'app_secret' => 'encrypted',
            'verified_at' => 'datetime',
            'received_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $connection): void {
            $connection->webhook_token = Str::random(40);
            $connection->verify_token = Str::random(32);
        });
    }

    /** Milik workspace yang sedang aktif. */
    public static function current(): ?self
    {
        return self::first();
    }

    public function isDemo(): bool
    {
        return $this->phone_number_id === self::DEMO;
    }

    public function api(): Graph
    {
        return $this->isDemo() ? new DemoGraph($this) : new Graph($this);
    }

    public function webhookUrl(): string
    {
        return route('whatsapp.webhook', $this->webhook_token);
    }

    /** Kiriman terakhir ditolak karena app secret tidak cocok. */
    public function hasWrongSecret(): bool
    {
        return $this->rejected_at !== null && ($this->received_at === null || $this->rejected_at->gt($this->received_at));
    }
}
