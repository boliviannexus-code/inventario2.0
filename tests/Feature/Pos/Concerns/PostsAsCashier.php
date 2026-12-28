<?php

namespace Tests\Feature\Pos\Concerns;

use App\Models\CashRegister;

trait PostsAsCashier
{
    protected function postAsCashier($uri, array $data = [], array $headers = [])
    {
        $user = auth()->user();
        if ($user) {
            $code = str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
            if (! $user->cash_code_hash) $user->update(['cash_code' => $code]);
            $data['cash_code'] ??= $code;
            if (! str_ends_with($uri, '/pos/open')) {
                $register = CashRegister::query()->where('user_id', $user->id)->where('status', 'open')->latest('opened_at')->first();
                if ($register) $this->withSession(['pos_point_id' => $register->point_of_sale_id]);
            }
        }
        return $this->post($uri, $data, $headers);
    }
    protected function postJsonAsCashier($uri, array $data = [], array $headers = [])
    {
        $user = auth()->user();
        $code = str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
        if (! $user->cash_code_hash) $user->update(['cash_code' => $code]);
        $register = CashRegister::query()->where('user_id', $user->id)->where('status', 'open')->latest('opened_at')->first();
        if ($register) $this->withSession(['pos_point_id' => $register->point_of_sale_id]);
        return $this->postJson($uri, $data + ['cash_code' => $code], $headers);
    }

}
