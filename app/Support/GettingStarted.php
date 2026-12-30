<?php

namespace App\Support;

use App\Filament\Pages\Tenancy\EditWorkspace;
use App\Filament\Resources\Contacts\ContactResource;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Memberships\MembershipResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invitation;
use App\Models\Product;
use App\Models\Workspace;

/** Langkah awal di dashboard admin perusahaan baru. Selesainya dilihat dari datanya, tidak dicentang sendiri. */
class GettingStarted
{
    /** @return list<array{title: string, note: string, url: string, done: bool}> kosong kalau sudah selesai atau disembunyikan */
    public static function steps(Workspace $workspace): array
    {
        if ($workspace->guide_hidden_at !== null) {
            return [];
        }

        $steps = [
            [
                'title' => 'Lengkapi profil perusahaan',
                'note' => 'Alamat dan cara pembayaran, untuk kop penawaran dan tagihan.',
                'url' => EditWorkspace::getUrl(),
                'done' => filled($workspace->address) && filled($workspace->payment_instructions),
            ],
            [
                'title' => 'Masukkan kontak',
                'note' => 'Impor dari Excel, atau ketik satu per satu.',
                'url' => ContactResource::getUrl('import'),
                'done' => Contact::exists(),
            ],
            [
                'title' => 'Isi katalog produk',
                'note' => 'Supaya penawaran tinggal memilih barang dan harganya.',
                'url' => ProductResource::getUrl(),
                'done' => Product::exists(),
            ],
            [
                'title' => 'Buat deal pertama',
                'note' => 'Satu peluang penjualan, dari prospek sampai menang.',
                'url' => DealResource::getUrl('create'),
                'done' => Deal::exists(),
            ],
            [
                'title' => 'Undang tim',
                'note' => 'Kirim undangan lewat email atau bagikan tautannya.',
                'url' => MembershipResource::getUrl(parameters: ['action' => 'invite']),
                'done' => $workspace->users()->count() > 1 || Invitation::exists(),
            ],
        ];

        return collect($steps)->every('done') ? [] : $steps;
    }
}
