<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Filament\Pages\Subscription;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\Plan;
use App\Models\Workspace;
use App\Support\Billing\BillingError;
use App\Support\Billing\Checkout;
use App\Support\Billing\DemoMidtrans;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pembayaran online oleh admin perusahaan, termasuk yang CRM-nya sudah tertutup. */
class BillingController extends Controller
{
    public function pay(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorizeAdmin($request, $workspace);

        $data = $request->validate([
            'plan' => ['required', 'integer'],
            'months' => ['required', 'integer', Rule::in([Payment::UPGRADE, ...Checkout::MONTHS])],
        ]);

        try {
            $order = $this->checkout()->start($workspace, Plan::findOrFail($data['plan']), (int) $data['months'], $request->user());
        } catch (BillingError $error) {
            return $this->back($workspace, $error);
        }

        return redirect()->away($order->url);
    }

    /** Pelanggan kembali ke sini dari Midtrans. Parameter di alamatnya diabaikan. */
    public function show(Request $request, Workspace $workspace, string $order): View
    {
        $order = $this->order($request, $workspace, $order);

        if ($order->status !== OrderStatus::Paid) {
            try {
                Checkout::make()?->check($order);
            } catch (BillingError) {
                // Tetap tampilkan keadaan terakhir; dicek lagi saat halaman dimuat ulang.
            }
        }

        return view('billing.order', [
            'workspace' => $workspace,
            'order' => $order,
            // Dibaca setelah pengecekan, karena bisa jadi baru saja dibuat di sana.
            'payment' => $order->payment_id ? Payment::withoutGlobalScopes()->find($order->payment_id) : null,
            'home' => $this->home($workspace),
            // Sering di awal, lalu makin jarang kalau halamannya ditinggal terbuka.
            'refresh' => $order->isOpen() ? min(600, max(10, intdiv((int) $order->created_at->diffInSeconds(now()), 10))) : null,
        ]);
    }

    public function cancel(Request $request, Workspace $workspace, string $order): RedirectResponse
    {
        $order = $this->order($request, $workspace, $order);

        try {
            $order = $this->checkout()->cancel($order);
        } catch (BillingError $error) {
            return $this->back($workspace, $error);
        }

        return $order->status === OrderStatus::Cancelled
            ? redirect()->to($this->home($workspace))
            : redirect()->route('billing.show', [$workspace, $order]);
    }

    public function demo(Request $request, Workspace $workspace, string $order): View
    {
        return view('billing.demo', ['workspace' => $workspace, 'order' => $this->demoOrder($request, $workspace, $order)]);
    }

    public function payDemo(Request $request, Workspace $workspace, string $order): RedirectResponse
    {
        $order = $this->demoOrder($request, $workspace, $order);
        DemoMidtrans::pay($order);

        return redirect()->route('billing.show', [$workspace, $order]);
    }

    private function demoOrder(Request $request, Workspace $workspace, string $code): PaymentOrder
    {
        abort_unless(DemoMidtrans::isAvailable(), 404);
        $order = $this->order($request, $workspace, $code);
        abort_unless($order->mode === DemoMidtrans::DEMO && $order->isOpen(), 404);

        return $order;
    }

    private function order(Request $request, Workspace $workspace, string $code): PaymentOrder
    {
        $this->authorizeAdmin($request, $workspace);

        return PaymentOrder::withoutGlobalScopes()
            ->where('workspace_id', $workspace->getKey())
            ->where('code', $code)
            ->firstOrFail();
    }

    private function authorizeAdmin(Request $request, Workspace $workspace): void
    {
        abort_unless($request->user()->roleIn($workspace) === Role::Admin, 404);
    }

    private function checkout(): Checkout
    {
        return Checkout::make() ?? abort(404);
    }

    private function back(Workspace $workspace, BillingError $error): RedirectResponse
    {
        return redirect()->to($this->home($workspace))->with('billing_error', $error->getMessage());
    }

    /** Halaman Langganan; kalau aksesnya tertutup, yang tampil di alamat ini halaman penutupannya. */
    private function home(Workspace $workspace): string
    {
        return Subscription::getUrl(panel: 'app', tenant: $workspace);
    }
}
