<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Rules\UniqueCashPin;
use App\Support\CashCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashPinController extends Controller
{
    public function edit(Request $request): View
    {
        abort_unless($request->user()->company_id !== null, 403);
        return view('account.cash-pin');
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->company_id !== null, 403);
        $data = $request->validateWithBag($request->input('from_account') === '1' ? 'pin' : 'default', [
            'current_password' => ['required', 'current_password'],
            'cash_code' => ['required', 'string', 'digits:4', 'confirmed', new UniqueCashPin((int) $request->user()->company_id, (int) $request->user()->id)],
        ]);
        CashCode::saveWithUniquePin(fn () => $request->user()->update(['cash_code' => $data['cash_code']]));
        return redirect()->route($request->input('from_account') === '1' ? 'account.edit' : 'account.cash-pin.edit')->with('success', 'Tu PIN de caja fue actualizado.');
    }
}
