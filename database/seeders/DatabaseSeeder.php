<?php

namespace Database\Seeders;

use App\Enums\InvoicePaymentMethod;
use App\Enums\Role;
use App\Enums\StageType;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Product;
use App\Models\QuickReply;
use App\Models\Quote;
use App\Models\SalesTarget;
use App\Models\Stage;
use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\LocalTime;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Data contoh untuk mencoba aplikasi di laptop. Semua password: "password". */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data contoh tidak boleh diisi di production.');
        }

        $user = fn (string $name, string $email) => User::factory()->create(compact('name', 'email'));

        $this->fill(
            'Maju Jaya',
            admin: $user('Andi Admin', 'admin@demo.test'),
            manager: $user('Mira Manajer', 'manajer@demo.test'),
            sales: [$user('Sari Sales', 'sales@demo.test'), $user('Budi Sales', 'sales2@demo.test')],
        );

        // Penjual CRM: membuka /pemilik, bukan anggota perusahaan mana pun.
        $user('Pemilik CRM', 'pemilik@demo.test')->forceFill(['is_platform_owner' => true])->save();

        // Yang pertama sudah berlangganan, yang kedua masih masa coba.
        Workspace::sole()->recordPayment(Plan::offered()->first(), months: 3, amount: 447_000, paidOn: LocalTime::today(), note: 'Transfer');

        // Perusahaan kedua, untuk membuktikan datanya terpisah.
        $this->fill('Toko Sebelah', admin: $user('Tono Sebelah', 'admin@sebelah.test'));
    }

    /** @param list<User> $sales */
    private function fill(string $name, User $admin, ?User $manager = null, array $sales = []): void
    {
        $workspace = Workspace::register($name, $admin);

        if ($manager) {
            $workspace->addMember($manager, Role::Manager);
        }

        foreach ($sales as $person) {
            $workspace->addMember($person, Role::Sales);
        }

        app(CurrentWorkspace::class)->run($workspace, function () use ($workspace, $admin, $sales): void {
            $owners = collect($sales ?: [$admin]);
            $stages = Stage::orderBy('position')->get();
            $tags = collect(['Prioritas', 'Pelanggan lama', 'Grosir'])->map(fn ($name) => Tag::create(compact('name')));

            QuickReply::create(['title' => 'Salam pembuka', 'body' => 'Halo {nama}, saya {saya}. Ada yang bisa kami bantu?']);
            QuickReply::create(['title' => 'Nomor rekening', 'body' => "Pembayaran bisa lewat transfer ke:\nBCA 1234567890 a.n. {$workspace->name}\n\nMohon kirim bukti transfernya di sini. Terima kasih."]);
            QuickReply::create(['title' => 'Jam buka', 'body' => 'Kami buka Senin sampai Sabtu, pukul 08.00 sampai 17.00 WIB.']);

            foreach ([['Mesin kasir', 'unit', 4_500_000], ['Printer struk', 'unit', 850_000], ['Kertas struk 58 mm', 'roll', 6_000], ['Pemasangan dan pelatihan', 'hari', 750_000]] as [$name, $unit, $price]) {
                Product::create(compact('name', 'unit', 'price'));
            }

            $workspace->update([
                'address' => 'Jl. Contoh No. 10, Jakarta',
                'phone' => '021 555 0100',
                'quote_tax_rate' => 11,
                'payment_instructions' => "Transfer ke BCA 1234567890 a.n. PT Maju Jaya.\nKirim bukti transfernya lewat WhatsApp.",
                'quote_terms' => "Pembayaran 50% di muka, sisanya setelah pekerjaan selesai.\nHarga sudah termasuk ongkos kirim.",
            ]);

            Company::factory(6)->create()->each(function (Company $company) use ($owners, $stages, $tags): void {
                Contact::factory(2)->create([
                    'company_id' => $company->id,
                    'owner_id' => $owners->random()->id,
                ])->each(function (Contact $contact) use ($stages, $tags): void {
                    $contact->tags()->attach($tags->random());

                    Deal::factory()->create([
                        'contact_id' => $contact->id,
                        'company_id' => $contact->company_id,
                        'owner_id' => $contact->owner_id,
                        'stage_id' => $stages->random()->id,
                    ]);
                });
            });

            // Deal yang sudah selesai di bulan-bulan sebelumnya, untuk grafik di dashboard.
            foreach (range(1, 5) as $monthsAgo) {
                Contact::inRandomOrder()->take(4)->get()->each(function (Contact $contact, int $index) use ($stages, $monthsAgo): void {
                    $deal = Deal::factory()->create([
                        'contact_id' => $contact->id,
                        'company_id' => $contact->company_id,
                        'owner_id' => $contact->owner_id,
                        'stage_id' => $stages->firstWhere('type', $index < 2 ? StageType::Won : StageType::Lost)->id,
                    ]);
                    $deal->forceFill(['closed_at' => LocalTime::monthStart(-$monthsAgo)->addDays(3 + $index * 5)])->save();
                });
            }

            // Follow-up contoh: terlambat, hari ini, dan minggu depan, plus satu riwayat.
            Deal::whereNull('closed_at')->orderByDesc('id')->take(6)->get()->each(function (Deal $deal, int $index): void {
                $for = ['deal_id' => $deal->id, 'owner_id' => $deal->owner_id];
                Activity::factory()->done()->create($for);
                Activity::factory()->create([...$for, 'due_at' => LocalTime::inDays([-1, 0, 7][$index % 3], 16)]);
            });

            foreach ($owners as $owner) {
                SalesTarget::set($owner->id, [LocalTime::month(-1), LocalTime::month(), LocalTime::month(1)], 75_000_000);
            }

            Deal::with('stage')->take(3)->get()->each(function (Deal $deal, int $index): void {
                $quote = Quote::create([
                    'deal_id' => $deal->id,
                    'contact_id' => $deal->contact_id,
                    'company_id' => $deal->company_id,
                    'owner_id' => $deal->owner_id,
                    'tax_rate' => 11,
                ]);
                $quote->items()->create(['description' => $deal->title, 'quantity' => 1, 'unit' => 'paket', 'unit_price' => $deal->value]);

                if ($index > 0) {
                    $quote->markSent(followUp: true);
                }

                // Satu penawaran yang sudah disetujui, dengan uang muka yang sudah dibayar dan pelunasan yang masih ditunggu.
                if ($index === 2) {
                    $quote->accept(closeDeal: false);
                    $downPayment = Invoice::fromQuote($quote->fresh(), 50);
                    $downPayment->markSent();
                    $downPayment->recordPayment($downPayment->total, LocalTime::today(), InvoicePaymentMethod::Transfer);
                    Invoice::fromQuote($quote->fresh())->markSent();
                }
            });
        });
    }
}
