@extends('layouts.admin')
@section('title', 'PIN de caja | Inventario POS')
@section('page-title', 'PIN de caja')
@section('content')
<div class="card form-panel"><div class="card-body">
    <p>Configura un PIN secreto de cuatro dígitos para confirmar tus ventas y egresos.</p>
    <form method="POST" action="{{ route('account.cash-pin.update') }}" autocomplete="off">
        @csrf @method('PUT')
        <div class="mb-3"><label class="form-label" for="current_password">Contraseña actual</label>
            <input class="form-control @error('current_password') is-invalid @enderror" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3"><label class="form-label" for="cash_code">Nuevo PIN de caja</label>
            <input class="form-control @error('cash_code') is-invalid @enderror" type="password" id="cash_code" name="cash_code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="new-password" required>
            @error('cash_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3"><label class="form-label" for="cash_code_confirmation">Confirmar PIN</label>
            <input class="form-control" type="password" id="cash_code_confirmation" name="cash_code_confirmation" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="new-password" required>
        </div>
        <button class="btn btn-primary" type="submit">Guardar PIN</button>
    </form>
</div></div>
@endsection
