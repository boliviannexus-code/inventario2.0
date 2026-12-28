@extends('layouts.admin')
@section('title', 'Mi cuenta | Inventario POS')
@section('page-title', 'Gestionar mi cuenta')
@section('content')
<div class="row g-3">
    <div class="col-lg-6"><div class="card"><div class="card-body">
        <h2 class="h3">Datos de la cuenta</h2>
        <div class="mb-3"><label class="form-label">Correo de acceso</label>
            <input class="form-control" type="email" value="{{ auth()->user()->email }}" readonly>
            <small class="text-secondary">El correo de acceso no se puede modificar desde esta página.</small>
        </div>
        <form method="POST" action="{{ route('account.name.update') }}">
            @csrf @method('PUT')
            <div class="mb-3"><label class="form-label" for="account-name">Nombre de usuario</label>
                <input class="form-control {{ $errors->name->has('name') ? 'is-invalid' : '' }}" id="account-name" name="name" value="{{ old('name', auth()->user()->name) }}" maxlength="255" required>
                @if($errors->name->has('name'))<div class="invalid-feedback">{{ $errors->name->first('name') }}</div>@endif
            </div>
            <button class="btn btn-primary" type="submit">Guardar nombre</button>
        </form>
    </div></div></div>
    <div class="col-lg-6"><div class="card"><div class="card-body">
        <h2 class="h3">Cambiar contraseña</h2>
        <form method="POST" action="{{ route('account.password.update') }}">
            @csrf @method('PUT')
            <div class="mb-3"><label class="form-label" for="account-current-password">Contraseña actual</label>
                <input class="form-control {{ $errors->password->has('current_password') ? 'is-invalid' : '' }}" id="account-current-password" name="current_password" type="password" autocomplete="current-password" required>
                @if($errors->password->has('current_password'))<div class="invalid-feedback">{{ $errors->password->first('current_password') }}</div>@endif
            </div>
            <div class="mb-3"><label class="form-label" for="account-password">Nueva contraseña</label>
                <input class="form-control {{ $errors->password->has('password') ? 'is-invalid' : '' }}" id="account-password" name="password" type="password" minlength="8" autocomplete="new-password" required>
                @if($errors->password->has('password'))<div class="invalid-feedback">{{ $errors->password->first('password') }}</div>@endif
                <small class="text-secondary">Mínimo 8 caracteres.</small>
            </div>
            <div class="mb-3"><label class="form-label" for="account-password-confirmation">Confirmar nueva contraseña</label>
                <input class="form-control" id="account-password-confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary" type="submit">Cambiar contraseña</button>
        </form>
    </div></div></div>
    @if(auth()->user()->company_id !== null)
    <div class="col-12"><div class="card"><div class="card-body">
        <h2 class="h3">PIN de caja</h2>
        <p>Configura el PIN de cuatro dígitos que utilizas para confirmar ventas y egresos.</p>
        <form method="POST" action="{{ route('account.cash-pin.update') }}" autocomplete="off">
            @csrf @method('PUT')
            <input type="hidden" name="from_account" value="1">
            <div class="mb-3"><label class="form-label" for="pin-current-password">Contraseña actual</label>
                <input class="form-control {{ $errors->pin->has('current_password') ? 'is-invalid' : '' }}" id="pin-current-password" name="current_password" type="password" autocomplete="current-password" required>
                @if($errors->pin->has('current_password'))<div class="invalid-feedback">{{ $errors->pin->first('current_password') }}</div>@endif
            </div>
            <div class="mb-3"><label class="form-label" for="account-pin">Nuevo PIN de caja</label>
                <input class="form-control {{ $errors->pin->has('cash_code') ? 'is-invalid' : '' }}" id="account-pin" name="cash_code" type="password" inputmode="numeric" pattern="[0-9]{4}" minlength="4" maxlength="4" autocomplete="new-password" required>
                @if($errors->pin->has('cash_code'))<div class="invalid-feedback">{{ $errors->pin->first('cash_code') }}</div>@endif
            </div>
            <div class="mb-3"><label class="form-label" for="account-pin-confirmation">Confirmar PIN</label>
                <input class="form-control" id="account-pin-confirmation" name="cash_code_confirmation" type="password" inputmode="numeric" pattern="[0-9]{4}" minlength="4" maxlength="4" autocomplete="new-password" required>
            </div>
            <button class="btn btn-primary" type="submit">Guardar PIN</button>
        </form>
    </div></div></div>
    @endif
</div>
@endsection
