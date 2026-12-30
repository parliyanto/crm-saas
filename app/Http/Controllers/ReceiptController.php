<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Payment;
use App\Support\CurrentWorkspace;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Bukti pembayaran langganan, untuk pembukuan pelanggan. */
class ReceiptController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $workspace = app(CurrentWorkspace::class)->get();
        abort_unless($request->user()->roleIn($workspace) === Role::Admin, 403);

        $payment = Payment::valid()->findOrFail((int) $request->route('payment'));

        return Pdf::loadView('billing.receipt', compact('payment', 'workspace'))
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->download("bukti-pembayaran-{$payment->receiptNumber()}.pdf");
    }
}
