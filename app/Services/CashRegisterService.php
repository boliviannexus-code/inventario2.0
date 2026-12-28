<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\CashRegisterExpense;
use App\Models\PaymentMethod;
use App\Models\PointOfSale;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Support\CompanyContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashRegisterService
{
    public function openForUser(array $data, User $user): CashRegister
    {
        if ($user->company_id === null) {
            throw ValidationException::withMessages(['point_of_sale_id' => 'Tu usuario debe pertenecer a una empresa para abrir caja.']);
        }
        return DB::transaction(function () use ($data, $user): CashRegister {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $lockedUser->is_active || ! $lockedUser->can('pos.access')) {
                throw ValidationException::withMessages(['point_of_sale_id' => 'Tu usuario debe estar activo y autorizado para abrir caja.']);
            }
            $this->ensureUserHasNoOpenRegister($user);

            $pointOfSale = PointOfSale::query()
                ->with('warehouse')
                ->where('is_active', true)
                ->when(CompanyContext::id($user), fn ($query, $companyId) => $query->where('company_id', $companyId))
                ->lockForUpdate()
                ->findOrFail((int) $data['point_of_sale_id']);


            return CashRegister::query()
                ->create([
                    'point_of_sale_id' => $pointOfSale->id,
                    'branch_id' => $pointOfSale->branch_id,
                    'user_id' => $user->id,
                    'opening_amount' => $data['opening_amount'],
                    'opened_at' => now(),
                    'status' => 'open',
                ])
                ->load(['pointOfSale.warehouse', 'branch', 'user']);
        });
    }

    public function openRegisterFor(User $user): ?CashRegister
    {
        return $this->openRegisterQueryFor($user)
            ->first();
    }

    public function verifyPin(User $user, string $code): void
    {
        $user->refresh();
        if (! $user->is_active || ! $user->can('pos.access') || ! $user->cash_code_hash
            || ! Hash::check($code, $user->cash_code_hash)) {
            throw ValidationException::withMessages(['cash_code' => 'Ingresa el PIN de caja del usuario que inició sesión.']);
        }
    }

    public function cashSummary(CashRegister $cashRegister): array
    {
        $openingCents = $this->moneyToCents($cashRegister->opening_amount);
        $cashSalesCents = $this->cashSalesCents((int) $cashRegister->id);
        $cashExpenseCents = $this->cashExpenseCents((int) $cashRegister->id);
        $payments = $this->paymentSummary((int) $cashRegister->id);
        $sales = $this->salesForSummary((int) $cashRegister->id);
        $expenses = $this->expensesForSummary((int) $cashRegister->id);
        $completedSales = Sale::query()
            ->where('cash_register_id', $cashRegister->id)
            ->where('status', 'completed');
        $salesCents = $this->moneyToCents((clone $completedSales)->sum('total'));

        return [
            'opening' => $openingCents / 100,
            'sales_total' => $salesCents / 100,
            'sales_count' => (clone $completedSales)->count(),
            'cash_sales' => $cashSalesCents / 100,
            'expenses' => $expenses->sum(fn ($expense) => $this->moneyToCents($expense->amount)) / 100,
            'cash_expenses' => $cashExpenseCents / 100,
            'available' => ($openingCents + $cashSalesCents - $cashExpenseCents) / 100,
            'payments' => $payments,
            'sales' => $sales,
            'expense_details' => $expenses,
        ];
    }

    public function registerExpense(array $data, User $user, ?int $pointOfSaleId = null): CashRegisterExpense
    {
        return DB::transaction(function () use ($data, $user, $pointOfSaleId): CashRegisterExpense {
            $cashRegister = $this->openRegisterQueryFor($user, CashRegister::query())
                ->when($pointOfSaleId, fn ($query) => $query->where('point_of_sale_id', $pointOfSaleId))
                ->lockForUpdate()
                ->first();

            if (! $cashRegister) {
                throw ValidationException::withMessages([
                    'amount' => 'Debes abrir caja antes de registrar egresos.',
                ])->errorBag('cashExpense');
            }

            $method = PaymentMethod::query()
                ->where('company_id', $cashRegister->pointOfSale->company_id)
                ->where('is_active', true)
                ->find($data['payment_method_id']);
            if (! $method) {
                throw ValidationException::withMessages([
                    'payment_method_id' => 'Selecciona un método de pago activo de esta empresa.',
                ])->errorBag('cashExpense');
            }

            $amountCents = $this->moneyToCents($data['amount']);
            if (strtolower(trim($method->name)) === 'efectivo') {
                $availableCents = $this->moneyToCents($cashRegister->opening_amount)
                    + $this->cashSalesCents((int) $cashRegister->id)
                    - $this->cashExpenseCents((int) $cashRegister->id);

                if ($amountCents > $availableCents) {
                    throw ValidationException::withMessages([
                        'amount' => 'No hay efectivo suficiente en esta caja para registrar el egreso.',
                    ])->errorBag('cashExpense');
                }
            }

            return CashRegisterExpense::query()->create([
                'cash_register_id' => $cashRegister->id,
                'point_of_sale_id' => $cashRegister->point_of_sale_id,
                'user_id' => $user->id,
                'payment_method_id' => $method->id,
                'payment_method_name' => $method->name,
                'responsible_name' => trim((string) $data['responsible_name']),
                'detail' => trim((string) $data['detail']),
                'amount' => $amountCents / 100,
                'spent_at' => now(),
            ]);
        });
    }

    public function closeForUser(array $data, User $user, ?int $pointOfSaleId = null): CashRegister
    {
        return DB::transaction(function () use ($data, $user, $pointOfSaleId): CashRegister {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $cashRegister = $this->openRegisterQueryFor($user, CashRegister::query())
                ->when($pointOfSaleId, fn ($query) => $query->where('point_of_sale_id', $pointOfSaleId))
                ->lockForUpdate()
                ->first();

            if (! $cashRegister) {
                throw ValidationException::withMessages([
                    'closing_amount' => 'No tienes una caja abierta para cerrar.',
                ])->errorBag('cashClose');
            }

            $cashRegister->update([
                'closing_amount' => $this->moneyToCents($data['closing_amount']) / 100,
                'closed_at' => now(),
                'status' => 'closed',
            ]);

            return $cashRegister->fresh(['pointOfSale', 'branch', 'user']);
        });
    }

    private function ensureUserHasNoOpenRegister(User $user): void
    {
        if (CashRegister::query()->where('user_id', $user->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages([
                'point_of_sale_id' => 'Ya tienes una caja abierta.',
            ]);
        }
    }

    private function openRegisterQueryFor(User $user, ?Builder $query = null): Builder
    {
        $query ??= CashRegister::query();

        return $query
            ->with(['pointOfSale.warehouse', 'branch'])
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->whereHas('pointOfSale', function (Builder $pointOfSale) use ($user): Builder {
                return $pointOfSale
                    ->when(CompanyContext::id($user), fn (Builder $query, int $companyId): Builder => $query->where('company_id', $companyId));
            })
            ->latest('opened_at');
    }

    private function cashSalesCents(int $cashRegisterId): int
    {
        return $this->moneyToCents(SalePayment::query()
            ->whereRaw("lower(trim(payment_method_name)) = 'efectivo'")
            ->whereHas('sale', fn ($sale) => $sale
                ->where('cash_register_id', $cashRegisterId)
                ->where('status', 'completed'))
            ->sum('amount'));
    }

    private function paymentSummary(int $cashRegisterId)
    {
        return SalePayment::query()
            ->selectRaw('payment_method_name, SUM(amount) as total, COUNT(*) as payments_count')
            ->whereHas('sale', fn ($sale) => $sale
                ->where('cash_register_id', $cashRegisterId)
                ->where('status', 'completed'))
            ->groupBy('payment_method_name')
            ->orderBy('payment_method_name')
            ->get()
            ->map(fn ($payment): array => [
                'name' => (string) $payment->payment_method_name,
                'total' => (float) $payment->total,
                'payments_count' => (int) $payment->payments_count,
            ]);
    }

    private function salesForSummary(int $cashRegisterId)
    {
        return Sale::query()
            ->with(['user', 'payments' => fn ($payments) => $payments->orderBy('payment_method_name')])
            ->where('cash_register_id', $cashRegisterId)
            ->orderByDesc('sale_date')
            ->get(['id', 'user_id', 'receipt_number', 'sale_date', 'total', 'status']);
    }

    private function expensesForSummary(int $cashRegisterId)
    {
        return CashRegisterExpense::query()
            ->with('user')
            ->where('cash_register_id', $cashRegisterId)
            ->orderByDesc('spent_at')
            ->get(['id', 'user_id', 'payment_method_name', 'responsible_name', 'detail', 'amount', 'spent_at']);
    }

    private function cashExpenseCents(int $cashRegisterId): int
    {
        return $this->moneyToCents(CashRegisterExpense::query()
            ->where('cash_register_id', $cashRegisterId)
            ->whereRaw("lower(trim(payment_method_name)) = 'efectivo'")
            ->sum('amount'));
    }

    private function moneyToCents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
