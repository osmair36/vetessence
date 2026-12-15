<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Services\PaymentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    public function index()
    {
        $invoices = Auth::guard('tutor')->user()->invoices()
            ->orderBy('created_at', 'desc')
            ->get();

        return view('portal.invoices.index', compact('invoices'));
    }

    public function show($id, \Illuminate\Http\Request $request, PaymentService $paymentService)
    {
        $tutor = Auth::guard('tutor')->user();
        $invoice = Invoice::withoutBranch()->findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $invoice), 404);

        $hasPixPortal = false;
        if ($invoice->branch_id) {
            $hasPixPortal = PaymentGateway::withoutBranch()->active()->where('provider', 'pix')
                ->whereIn('channel', ['portal', 'both'])
                ->where('branch_id', $invoice->branch_id)
                ->exists();
        }
        if (!$hasPixPortal) {
            $hasPixPortal = PaymentGateway::withoutBranch()->active()->where('provider', 'pix')
                ->whereIn('channel', ['portal', 'both'])
                ->whereNull('branch_id')
                ->exists();
        }

        if ($invoice->status === 'pending' && !$invoice->pix_code && $hasPixPortal) {
            $invoice->generatePixCode();
            $invoice->refresh();
        }

        // Segurança (Fase 1): confirmações de pagamento ocorrem EXCLUSIVAMENTE via webhook autenticado (POST)
        // ou consulta autenticada no servidor — nunca via parâmetro GET ?payment_id= na visualização da fatura.

        $hasPortalGateway = PaymentGateway::withoutBranch()->active()
            ->whereIn('channel', ['portal', 'both'])
            ->whereNull('branch_id')
            ->exists();

        if (!$hasPortalGateway && $invoice->branch_id) {
            $hasPortalGateway = PaymentGateway::withoutBranch()->active()
                ->whereIn('channel', ['portal', 'both'])
                ->where('branch_id', $invoice->branch_id)
                ->exists();
        }

        return view('portal.invoices.show', compact('invoice', 'hasPortalGateway', 'hasPixPortal'));
    }

    public function checkout($id, PaymentService $paymentService)
    {
        $tutor = Auth::guard('tutor')->user();
        $invoice = Invoice::withoutBranch()->findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $invoice), 404);

        if ($invoice->status === 'paid') {
            return response()->json(['success' => false, 'message' => 'Fatura já foi paga.'], 400);
        }

        $result = $paymentService->checkout($invoice);

        if ($result['success'] && $result['redirect_url']) {
            return response()->json($result);
        }

        if ($result['success'] && !$result['redirect_url']) {
            $invoice->refresh();
            $result['pix_code'] = view('portal.invoices._pix', compact('invoice'))->render();
            return response()->json($result);
        }

        return response()->json($result, 422);
    }

    public function download($id)
    {
        $tutor = Auth::guard('tutor')->user();
        $invoice = Invoice::withoutBranch()->with('items')->findOrFail($id);
        abort_unless(Gate::forUser($tutor)->allows('view', $invoice), 404);

        $filename = 'fatura-' . ($invoice->invoice_number ?? $invoice->id) . '.pdf';

        $pdf = Pdf::loadView('portal.invoices.pdf', compact('invoice'));

        return $pdf->download($filename);
    }
}
