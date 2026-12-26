<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Support\CompanyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountsPayableController extends Controller
{
    private function authorizePurchase(Purchase $purchase): void
    {
        abort_unless(CompanyContext::canOperate() && CompanyContext::belongsToUser($purchase->warehouse?->company_id, auth()->user()), 403);
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('accounts-payable.view') && CompanyContext::canOperate(), 403);
        $filters = $request->validate(['search' => 'nullable|string|max:255', 'status' => 'nullable|in:all,unknown,paid,pending,partial,overdue']);
        $purchases = Purchase::with(['warehouse', 'supplier', 'manufacturer', 'payments'])
            ->where('entry_type', 'purchase')->where('status', 'completed')
            ->whereHas('warehouse', fn ($q) => $q->when(CompanyContext::id(), fn ($q, $id) => $q->where('company_id', $id)))
            ->latest('purchase_date')->get();
        $statusLabels = ['unknown' => 'Sin información de pago', 'paid' => 'Pagado', 'pending' => 'Pendiente', 'partial' => 'Pago parcial', 'overdue' => 'Vencido'];
        $groups = $purchases->groupBy(fn ($purchase) => $purchase->warehouse->company_id.':'.$purchase->originKey())
            ->map(function ($items) use ($filters, $statusLabels) {
                $first = $items->first();
                if (! empty($filters['search']) && ! str_contains(mb_strtolower($first->originLabel()), mb_strtolower($filters['search']))) return null;
                $filtered = $items->filter(fn ($purchase) => empty($filters['status']) || $filters['status'] === 'all' || $purchase->paymentStatus() === $statusLabels[$filters['status']]);
                if ($filtered->isEmpty()) return null;
                return ['name' => $first->originLabel(), 'items' => $filtered, 'total' => $filtered->reduce(fn ($sum, $p) => bcadd($sum, $p->total, 2), '0.00'),
                    'paid' => $filtered->reduce(fn ($sum, $p) => bcadd($sum, $p->paidAmount(), 2), '0.00'),
                    'balance' => $filtered->whereNotNull('payment_condition')->reduce(fn ($sum, $p) => bcadd($sum, $p->paymentBalance(), 2), '0.00')];
            })->filter()->values();
        return view('accounts-payable.index', compact('groups', 'filters'));
    }

    public function show(Purchase $purchase): View
    {
        abort_unless(auth()->user()->can('accounts-payable.view'), 403);
        $this->authorizePurchase($purchase);
        abort_unless($purchase->entry_type === 'purchase' && $purchase->status === 'completed', 404);
        $purchase->load(['warehouse', 'supplier', 'manufacturer', 'payments.user', 'payments.voidedBy']);
        return view('accounts-payable.show', compact('purchase'));
    }

    public function classify(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless($request->user()->can('accounts-payable.pay'), 403);
        $this->authorizePurchase($purchase);
        $data = $request->validate(['payment_condition' => 'required|in:cash,credit', 'payment_due_date' => 'nullable|required_if:payment_condition,credit|date_format:Y-m-d']);
        DB::transaction(function () use ($purchase, $data) {
            $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->status !== 'completed' || $purchase->entry_type !== 'purchase' || $purchase->payment_condition !== null) {
                throw ValidationException::withMessages(['payment_condition' => 'Esta compra ya fue clasificada o no está disponible.']);
            }
            $purchase->update(['payment_condition' => $data['payment_condition'], 'payment_due_date' => $data['payment_condition'] === 'credit' ? $data['payment_due_date'] : null]);
        });
        return back()->with('success', 'Condición registrada. Agrega los pagos conocidos con sus fechas reales.');
    }

    public function pay(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless($request->user()->can('accounts-payable.pay'), 403);
        $this->authorizePurchase($purchase);
        $data = $request->validate(['amount' => 'required|numeric|decimal:0,2|gt:0|max:9999999999.99', 'paid_on' => 'required|date_format:Y-m-d', 'method' => 'required|string|max:255', 'reference' => 'nullable|string|max:255']);
        DB::transaction(function () use ($purchase, $data, $request) {
            $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->status !== 'completed' || $purchase->entry_type !== 'purchase' || ! $purchase->payment_condition) {
                throw ValidationException::withMessages(['amount' => 'Clasifica primero una compra confirmada.']);
            }
            if (bccomp($data['amount'], $purchase->paymentBalance(), 2) > 0) {
                throw ValidationException::withMessages(['amount' => 'El pago no puede superar el saldo pendiente.']);
            }
            $purchase->payments()->create($data + ['user_id' => $request->user()->id]);
        }, 3);
        return back()->with('success', 'Pago registrado correctamente.');
    }

    public function voidPayment(Request $request, Purchase $purchase, PurchasePayment $payment): RedirectResponse
    {
        abort_unless($request->user()->can('accounts-payable.void'), 403);
        $this->authorizePurchase($purchase);
        $data = $request->validate(['void_reason' => 'required|string|max:1000']);
        DB::transaction(function () use ($purchase, $payment, $data, $request) {
            $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);
            $payment = $purchase->payments()->lockForUpdate()->findOrFail($payment->id);
            if ($purchase->status !== 'completed' || $payment->voided_at) throw ValidationException::withMessages(['payment' => 'El pago ya está anulado o la compra no está disponible.']);
            $payment->update(['voided_at' => now(), 'voided_by' => $request->user()->id, 'void_reason' => $data['void_reason']]);
        }, 3);
        return back()->with('success', 'Pago anulado; el saldo fue actualizado.');
    }
}
