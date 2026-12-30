<?php

namespace App\Models;

use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Enums\LeadSource;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Formulir yang dibuka calon pelanggan tanpa login. Isiannya diproses App\Support\WebFormSubmission.
 */
class WebForm extends Model
{
    use BelongsToWorkspace;

    public const MAX = 20;

    public const DEFAULT_COLOR = '#0f766e';

    /** Isian bawaan => judulnya. Nama selalu ada di paling atas. */
    public const FIELDS = [
        'phone' => 'Nomor WhatsApp',
        'email' => 'Email',
        'company' => 'Nama perusahaan',
        'job_title' => 'Jabatan',
        'message' => 'Pesan',
    ];

    protected $fillable = [
        'is_active', 'name', 'title', 'intro', 'fields', 'button', 'color', 'note', 'thanks',
        'source', 'tag_id', 'creates_deal', 'pipeline_id', 'assignees',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'fields' => 'array',
            'source' => LeadSource::class,
            'creates_deal' => 'boolean',
            'assignees' => 'array',
            'last_submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $form) => $form->token = Str::random(24));

        // Pilihan di form berupa teks; disimpan sebagai angka supaya bisa dibandingkan dengan id anggota.
        static::saving(fn (self $form) => $form->assignees = array_values(array_unique(array_map(intval(...), $form->assignees ?? []))));
    }

    protected function workspaceReferences(): array
    {
        return ['tag_id' => 'tags', 'pipeline_id' => 'pipelines'];
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    public static function findPublic(string $token): ?self
    {
        return self::withoutGlobalScopes()
            ->with('workspace')
            ->where('token', $token)
            ->where('is_active', true)
            ->whereHas('workspace', fn (Builder $query) => $query->accessible())
            ->first();
    }

    public function url(bool $embed = false): string
    {
        return route('web-forms.show', ['token' => $this->token, ...($embed ? ['embed' => 1] : [])]);
    }

    /** Kode untuk ditempel di website. Skripnya hanya menyesuaikan tinggi; tanpa itu formulir tetap jalan. */
    public function embedCode(): string
    {
        $id = 'formulir-'.Str::lower(substr($this->token, 0, 8));

        return '<iframe id="'.$id.'" src="'.e($this->url(embed: true)).'" title="'.e($this->title).'" style="width:100%;border:0" height="700" loading="lazy"></iframe>'."\n"
            ."<script>addEventListener('message',function(e){var f=document.getElementById('{$id}');if(f&&e.source===f.contentWindow&&e.data&&e.data.crmForm>0)f.style.height=e.data.crmForm+'px'})</script>";
    }

    /** @return array<string, string> semua isian yang bisa dipasang => judul bawaannya */
    public static function availableFields(): array
    {
        return [...self::FIELDS, ...CustomField::for(CustomFieldEntity::Contact)->mapWithKeys(fn (CustomField $field): array => [$field->key() => $field->label])];
    }

    /**
     * Isian yang tampil, sesuai urutannya. Kolom tambahan yang sudah dihapus atau disembunyikan dilewati.
     *
     * @return list<array{key: string, label: string, required: bool, type: string, choices: array<string, string>, custom: ?CustomField}>
     */
    public function inputs(): array
    {
        $custom = CustomField::for(CustomFieldEntity::Contact)->keyBy(fn (CustomField $field): string => $field->key());
        $inputs = [['key' => 'name', 'label' => 'Nama', 'required' => true, 'type' => 'text', 'choices' => [], 'custom' => null]];

        foreach ($this->fields as $field) {
            $extra = $custom->get($field['key']);

            if (! $extra && ! isset(self::FIELDS[$field['key']])) {
                continue;
            }

            $inputs[] = [
                'key' => $field['key'],
                'label' => $field['label'] ?? null ?: $extra->label ?? self::FIELDS[$field['key']],
                'required' => (bool) ($field['required'] ?? false),
                'type' => match (true) {
                    $extra !== null => match ($extra->type) {
                        CustomFieldType::Date => 'date',
                        CustomFieldType::Select, CustomFieldType::YesNo => 'select',
                        CustomFieldType::Number, CustomFieldType::Money => 'number',
                        default => 'text',
                    },
                    $field['key'] === 'phone' => 'tel',
                    $field['key'] === 'email' => 'email',
                    $field['key'] === 'message' => 'textarea',
                    default => 'text',
                },
                'choices' => $extra?->choices() ?? [],
                'custom' => $extra,
            ];
        }

        return $inputs;
    }

    /** Warna tulisan di atas tombol, hitam atau putih, mana yang lebih terbaca. */
    public function buttonTextColor(): string
    {
        [$red, $green, $blue] = array_map(function (string $hex): float {
            $value = hexdec($hex) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($this->color, '#'), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue > 0.179 ? '#000000' : '#ffffff';
    }
}
