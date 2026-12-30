<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\CustomField;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Daftar pendek yang dipakai sebagai rujukan id. Selalu dikirim lengkap, tanpa halaman. */
class ReferenceController extends Controller
{
    /** Alamat => penjelasannya, untuk dokumentasi. */
    public const PATHS = [
        'me' => 'Perusahaan dan hak kunci yang dipakai. Cocok untuk mencoba apakah kuncinya benar.',
        'stages' => 'Tahap pipeline: id, name, type (open, won, lost), pipeline_id, dan pipeline (namanya). Pipeline yang utama tampil paling dulu.',
        'members' => 'Anggota tim: id, name, email, dan role. Id-nya dipakai sebagai owner_id.',
        'tags' => 'Tag kontak: id dan name.',
        'custom-fields' => 'Kolom tambahan: key (dipakai di "custom"), entity, label, type, dan options.',
    ];

    public function __construct(private readonly CurrentWorkspace $current) {}

    public function me(Request $request): JsonResponse
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');

        return $this->json([
            'workspace' => $this->current->get()->name,
            'key' => $key->name,
            'can_write' => $key->can_write,
            'timezone' => config('crm.timezone'),
        ]);
    }

    public function stages(): JsonResponse
    {
        return $this->json(Stage::ordered()->with('pipeline')->get()->map(fn (Stage $stage): array => [
            'id' => $stage->id, 'name' => $stage->name, 'type' => $stage->type->value, 'pipeline_id' => $stage->pipeline_id, 'pipeline' => $stage->pipeline->name,
        ])->all());
    }

    public function members(): JsonResponse
    {
        return $this->json($this->current->get()->users()->orderBy('users.name')->get()->map(fn (User $user): array => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->pivot->role,
        ])->all());
    }

    public function tags(): JsonResponse
    {
        return $this->json(Tag::orderBy('name')->get(['id', 'name'])->toArray());
    }

    public function customFields(): JsonResponse
    {
        return $this->json(CustomField::where('is_active', true)->orderBy('entity')->orderBy('position')->orderBy('id')->get()->map(fn (CustomField $field): array => [
            'key' => $field->key(),
            'entity' => $field->entity->value,
            'label' => $field->label,
            'type' => $field->type->value,
            'options' => $field->options === null ? null : array_column($field->options, 'label'),
        ])->all());
    }

    /** @param array<mixed> $data */
    private function json(array $data): JsonResponse
    {
        return response()->json(['data' => $data], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
