<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\VoidSaleRequest;
use App\Models\CashRegister;
use App\Models\Sale;
use App\Services\CashRegisterService;
use App\Services\SaleService;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function __construct(
        private readonly CashRegisterService $cashRegisters,
        private readonly SaleService $sales
    ) {}

    public function index(): View
    {
        abort_unless(auth()->user()?->can('sales.view'), 403);

        $cashRegisters = CashRegister::query()
            ->with(['pointOfSale', 'branch', 'user'])
            ->withCount('sales')
            ->withSum('sales as sales_total', 'total')
            ->withSum('expenses as expenses_total', 'amount')
            ->when(CompanyContext::id(), fn ($query, $companyId) => $query->whereHas('pointOfSale', fn ($pointOfSale) => $pointOfSale->where('company_id', $companyId)))
            ->latest('opened_at')
            ->paginate(15);

        return view('sales.index', compact('cashRegisters'));
    }

    public function show(CashRegister $cashRegister): View
    {
        abort_unless(auth()->user()?->can('sales.view'), 403);
        abort_unless(CompanyContext::belongsToUser($cashRegister->pointOfSale?->company_id, auth()->user()), 403);

        $cashRegister->load(['pointOfSale', 'branch', 'user']);

        $cashSummary = $this->cashRegisters->cashSummary($cashRegister);
        $cashSummary['sales']->load(['allocations.variant:id,name', 'allocations.sourceSupplier:id,name', 'allocations.sourceManufacturer:id,name', 'allocations.batch', 'allocations.location', 'allocations.product', 'details.product.manufacturer', 'details.product.brand', 'details.product.legacyDetail.pharmaceuticalForm', 'details.product.legacyDetail.concentration']);

        return view('sales.show', [
            'cashRegister' => $cashRegister,
            'cashSummary' => $cashSummary,
        ]);
    }

    public function closeRegister(Request $request, CashRegister $cashRegister): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->hasRole('super_admin') && $actor->company_id !== null
            && (int) $cashRegister->pointOfSale?->company_id === (int) $actor->company_id, 403);
        $data = $request->validate(['closing_amount' => ['required', 'numeric', 'min:0']]);
        DB::transaction(function () use ($cashRegister, $data, $actor): void {
            User::withTrashed()->whereKey($cashRegister->user_id)->lockForUpdate()->firstOrFail();
            $register = CashRegister::query()->whereKey($cashRegister->id)->lockForUpdate()->firstOrFail();
            if ($register->status !== 'open') {
                throw ValidationException::withMessages(['closing_amount' => 'Esta caja ya está cerrada.']);
            }
            $register->update(['closing_amount' => $data['closing_amount'], 'closed_at' => now(), 'status' => 'closed']);
            Log::info('Cash register closed by super administrator', [
                'actor_id' => $actor->id, 'owner_id' => $register->user_id, 'cash_register_id' => $register->id,
                'company_id' => $actor->company_id, 'closing_amount' => $data['closing_amount'],
            ]);
        });
        return redirect()->route('sales.cash-registers.show', $cashRegister)->with('success', 'Caja cerrada correctamente.');
    }

    public function void(VoidSaleRequest $request, Sale $sale): JsonResponse|RedirectResponse
    {
        abort_unless(CompanyContext::belongsToUser($sale->warehouse?->company_id, $request->user()), 403);

        $this->sales->void($sale, (string) $request->validated('void_reason'), (int) $request->user()->id);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Venta anulada y stock devuelto correctamente.',
            ]);
        }

        return redirect()
            ->route('sales.cash-registers.show', $sale->cash_register_id)
            ->with('success', 'Venta anulada y stock devuelto correctamente.');
    }
}
