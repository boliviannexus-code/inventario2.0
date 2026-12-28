<?php

namespace Tests\Feature\Account;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_manage_own_name_but_cannot_change_email(): void
    {
        $user = User::factory()->for(Company::factory())->create(['email' => 'original@example.test']);
        $this->actingAs($user)->get(route('account.edit'))->assertOk()->assertSee('original@example.test')->assertSee('Guardar PIN');
        $this->put(route('account.name.update'), ['name' => 'Nombre nuevo', 'email' => 'otro@example.test'])->assertRedirect(route('account.edit'));
        $this->assertSame('Nombre nuevo', $user->fresh()->name);
        $this->assertSame('original@example.test', $user->fresh()->email);
    }

    public function test_password_change_requires_current_password_and_confirmation(): void
    {
        $user = User::factory()->create(['password' => 'password123']);
        $this->actingAs($user)->put(route('account.password.update'), ['current_password' => 'incorrecta', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasErrorsIn('password', 'current_password');
        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
        $this->put(route('account.password.update'), ['current_password' => 'password123', 'password' => 'new-password', 'password_confirmation' => 'distinta'])->assertSessionHasErrorsIn('password', 'password');
        $this->put(route('account.password.update'), ['current_password' => 'password123', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertRedirect(route('account.edit'));
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_pin_can_be_changed_from_account_with_current_password(): void
    {
        $user = User::factory()->for(Company::factory())->create(['password' => 'password123', 'cash_code' => '0012']);
        $payload = ['from_account' => '1', 'current_password' => 'incorrecta', 'cash_code' => '0009', 'cash_code_confirmation' => '0009'];
        $this->actingAs($user)->put(route('account.cash-pin.update'), $payload)->assertSessionHasErrorsIn('pin', 'current_password');
        $this->assertTrue(Hash::check('0012', $user->fresh()->cash_code_hash));
        $payload['current_password'] = 'password123';
        $this->put(route('account.cash-pin.update'), $payload)->assertRedirect(route('account.edit'));
        $this->assertTrue(Hash::check('0009', $user->fresh()->cash_code_hash));
    }

    public function test_account_requires_authentication(): void
    {
        $this->get(route('account.edit'))->assertRedirect(route('login'));
        $this->put(route('account.name.update'), ['name' => 'Otro'])->assertRedirect(route('login'));
    }
}
