<?php

namespace App\Support\WhatsApp;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Berkas yang akan dikirim ke pelanggan. Jenisnya dibaca dari isinya, bukan dari namanya. */
readonly class Attachment
{
    /** Batas dari Meta. Dokumen boleh sampai 100 MB, tetapi disamakan dengan video supaya server tidak cepat penuh. */
    public const MAX_MEGABYTES = ['image' => 5, 'video' => 16, 'document' => 16];

    /** Keterangan paling panjang menurut Meta. */
    public const MAX_CAPTION = 1024;

    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'mp4', '3gp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt'];

    private const MEDIA = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/3gpp' => '3gp', 'application/pdf' => 'pdf',
    ];

    /** Berkas Office sering hanya dikenali sebagai wadahnya, jadi jenis pastinya diambil dari nama. */
    private const OFFICE = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'doc' => 'application/msword',
        'xls' => 'application/vnd.ms-excel',
        'ppt' => 'application/vnd.ms-powerpoint',
    ];

    private const OLD_OFFICE = ['application/x-ole-storage', 'application/cdfv2', 'application/vnd.ms-office'];

    private function __construct(
        public string $type,
        public string $mime,
        public ?string $name,
        private string $extension,
        private ?string $source = null,
        private ?string $contents = null,
    ) {}

    /** PDF buatan CRM sendiri, misalnya penawaran. */
    public static function pdf(string $name, string $contents): self
    {
        return new self('document', 'application/pdf', self::fullName($name, 'pdf'), 'pdf', contents: $contents);
    }

    public static function from(UploadedFile $file): self
    {
        $source = $file->getRealPath();

        if (! $source || ! is_file($source)) {
            throw new GraphError('Berkasnya sudah tidak ada di server. Pilih ulang.');
        }

        $name = trim(preg_replace('/[\p{C}\/\\\\]+/u', ' ', mb_scrub($file->getClientOriginalName())));
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $label = Str::limit($name, 60);
        $mime = self::mime(strtolower((string) mime_content_type($source)), $extension)
            ?? throw new GraphError("{$label} tidak bisa dikirim. Yang diterima WhatsApp: foto JPG atau PNG, video MP4, PDF, Word, Excel, PowerPoint, dan TXT.");
        $type = in_array($kind = strtok($mime, '/'), ['image', 'video'], true) ? $kind : 'document';
        $limit = self::MAX_MEGABYTES[$type];

        if (filesize($source) > $limit * 1024 * 1024) {
            throw new GraphError("{$label} terlalu besar. ".['image' => 'Foto', 'video' => 'Video', 'document' => 'Dokumen'][$type]." paling besar {$limit} MB.");
        }

        $extension = self::MEDIA[$mime] ?? $extension;

        return new self($type, $mime, $type === 'document' ? self::fullName($name, $extension) : null, $extension, $source);
    }

    /** @return string letak salinannya di disk "local" */
    public function store(int $workspaceId): string
    {
        $path = "chat/{$workspaceId}/".Str::ulid();
        $contents = $this->contents ?? fopen($this->source, 'rb');
        $isStored = Storage::disk('local')->put($path, $contents);

        if (is_resource($contents)) {
            fclose($contents);
        }

        return $isStored ? $path : throw new GraphError('Berkas gagal disimpan di server. Belum ada yang terkirim.');
    }

    /** Nama untuk Meta saat mengunggah. Yang dilihat pelanggan ada di content(). */
    public function uploadName(): string
    {
        return "berkas.{$this->extension}";
    }

    /** @return array<string, mixed> */
    public function content(string $mediaId, string $caption): array
    {
        return ['type' => $this->type, $this->type => array_filter([
            'id' => $mediaId,
            'filename' => $this->name,
            'caption' => $caption,
        ], filled(...))];
    }

    private static function mime(string $detected, string $extension): ?string
    {
        return match (true) {
            isset(self::MEDIA[$detected]) => $detected,
            in_array($extension, ['docx', 'xlsx', 'pptx'], true) => in_array($detected, [self::OFFICE[$extension], 'application/zip', 'application/octet-stream'], true) ? self::OFFICE[$extension] : null,
            in_array($extension, ['doc', 'xls', 'ppt'], true) => in_array($detected, [self::OFFICE[$extension], ...self::OLD_OFFICE], true) ? self::OFFICE[$extension] : null,
            $extension === 'txt' && str_starts_with($detected, 'text/') => 'text/plain',
            default => null,
        };
    }

    /** HP pelanggan memilih aplikasi pembuka dari akhiran nama berkas. */
    private static function fullName(string $name, string $extension): string
    {
        $base = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === $extension ? mb_substr($name, 0, -strlen($extension) - 1) : $name;

        return (mb_substr(trim($base), 0, 180) ?: 'dokumen').".{$extension}";
    }
}
