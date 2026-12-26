<?php

namespace Tests\Feature\Purchases;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Presentation;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AccountsPayableTest extends TestCase
{
    use RefreshDatabase;

    private array $entry;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::factory()->create();
        $this->user = User::factory()->for($company)->create();
        foreach (['purchases.create', 'purchases.view', 'purchases.void', 'accounts-payable.view', 'accounts-payable.pay', 'accounts-payable.void'] as $ability) $this->user->givePermissionTo(Permission::findOrCreate($ability));
        $this->actingAs($this->user);
        $warehouse = Warehouse::factory()->for(Branch::factory()->for($company)->create())->create();
        $product = Product::factory()->for($company)->create();
        $unit = Presentation::factory()->for($company)->create(['units_per_package' => 1]);
        $this->entry = ['entry_type' => 'purchase', 'entry_key' => Str::uuid()->toString(), 'warehouse_id' => $warehouse->id,
            'supplier_id' => Supplier::factory()->for($company)->create()->id, 'purchase_date' => today()->toDateString(),
            'items' => [['product_id' => $product->id, 'presentation_id' => $unit->id, 'package_quantity' => 2, 'unit_price' => '50.00']]];
    }

    public function test_credit_payments_are_audited_and_do_not_affect_cash(): void
    {
        $entry = $this->entry + ['payment_condition' => 'credit', 'payment_due_date' => today()->subDay()->toDateString(), 'initial_payment' => '20.00', 'initial_payment_method' => 'Transferencia'];
        $this->post(route('purchases.store'), $entry)->assertSessionHasNoErrors();
        $purchase = Purchase::sole();
        $this->assertSame('80.00', $purchase->paymentBalance());
        $this->assertSame('Vencido', $purchase->paymentStatus());
        $this->get(route('accounts-payable.index'))->assertOk()->assertSee('Vencido');
        $this->get(route('accounts-payable.show', $purchase))->assertOk()->assertSee('Transferencia');
        $payment = ['amount' => '30.00', 'paid_on' => today()->toDateString(), 'method' => 'Efectivo'];
        $this->post(route('accounts-payable.pay', $purchase), $payment)->assertSessionHasNoErrors();
        $this->assertSame('50.00', $purchase->fresh()->paymentBalance());
        $this->post(route('accounts-payable.pay', $purchase), ['amount' => '51.00'] + $payment)->assertSessionHasErrors('amount');
        $this->post(route('purchases.void', $purchase), ['void_reason' => 'Corrección'])->assertSessionHasErrors('purchase');
        $newPayment = $purchase->payments()->latest('id')->firstOrFail();
        $this->post(route('accounts-payable.void', [$purchase, $newPayment]), ['void_reason' => 'Error'])->assertSessionHasNoErrors();
        $this->assertSame('80.00', $purchase->fresh()->paymentBalance());
        $this->assertNotNull($newPayment->fresh()->voided_at);
        $this->assertDatabaseCount('cash_register_expenses', 0);
        $this->assertDatabaseCount('sale_payments', 0);
    }

    public function test_cash_legacy_and_drafts_are_handled_without_inventing_history(): void
    {
        $this->post(route('purchases.store'), $this->entry + ['payment_condition' => 'cash', 'initial_payment_method' => 'Efectivo'])->assertSessionHasNoErrors();
        $cash = Purchase::sole();
        $this->assertSame('Pagado', $cash->paymentStatus());
        $this->entry['entry_key'] = Str::uuid()->toString();
        $this->post(route('purchases.store'), $this->entry)->assertSessionHasNoErrors();
        $legacy = Purchase::latest('id')->firstOrFail();
        $this->assertSame('Sin información de pago', $legacy->paymentStatus());
        $this->post(route('accounts-payable.classify', $legacy), ['payment_condition' => 'credit', 'payment_due_date' => today()->addDays(10)->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('Pendiente', $legacy->fresh()->paymentStatus());
        $this->assertSame(0, $legacy->payments()->count());
        $this->entry['entry_key'] = Str::uuid()->toString();
        $this->post(route('purchases.store'), $this->entry + ['action' => 'draft', 'payment_condition' => 'credit', 'initial_payment' => '15', 'initial_payment_method' => 'Transferencia'])->assertSessionHasNoErrors();
        $draft = Purchase::latest('id')->firstOrFail();
        $this->assertSame(0, $draft->payments()->count());
        $this->get(route('purchases.edit', $draft))->assertOk()->assertSee('Transferencia');
    }

    public function test_final_payment_and_voided_payments_allow_purchase_reversal(): void
    {
        $this->post(route('purchases.store'), $this->entry + ['payment_condition' => 'credit', 'payment_due_date' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $purchase = Purchase::sole();
        $this->post(route('accounts-payable.pay', $purchase), ['amount' => '100.00', 'paid_on' => today()->toDateString(), 'method' => 'Transferencia'])->assertSessionHasNoErrors();
        $this->assertSame('Pagado', $purchase->fresh()->paymentStatus());
        $payment = $purchase->payments()->sole();
        $this->post(route('accounts-payable.void', [$purchase, $payment]), ['void_reason' => 'Pago equivocado'])->assertSessionHasNoErrors();
        $this->post(route('purchases.void', $purchase), ['void_reason' => 'Ingreso equivocado'])->assertSessionHasNoErrors();
        $this->assertSame('voided', $purchase->fresh()->status);
        $this->assertNotNull($payment->fresh()->voided_at);
    }

    public function test_due_date_permissions_and_company_isolation(): void
    {
        $this->post(route('purchases.store'), $this->entry + ['payment_condition' => 'credit'])->assertSessionHasErrors('payment_due_date');
        $this->assertDatabaseCount('purchases', 0);
        $this->post(route('purchases.store'), $this->entry + ['payment_condition' => 'credit', 'payment_due_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $purchase = Purchase::sole();
        $other = User::factory()->for(Company::factory()->create())->create();
        $other->givePermissionTo('accounts-payable.view');
        $this->actingAs($other)->get(route('accounts-payable.show', $purchase))->assertForbidden();
        $this->actingAs($other)->post(route('accounts-payable.pay', $purchase), [])->assertForbidden();
        $this->get(route('accounts-payable.index'))->assertOk()->assertDontSee($purchase->reference);
    }
}
