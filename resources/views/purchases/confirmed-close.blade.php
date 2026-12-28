@extends('layouts.admin')
@section('title', 'Ingreso confirmado | Inventario POS')
@section('page-title', 'Ingreso confirmado')
@section('content')
<p class="text-secondary">Si la pestaña no se cierra, puedes cerrarla manualmente.</p>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    window.Swal.fire({
        icon: 'success',
        title: 'Ingreso registrado correctamente',
        text: @json('Comprobante: '.$purchase->reference),
        confirmButtonText: 'Aceptar',
        allowOutsideClick: false,
        allowEscapeKey: false,
    }).then(result => {
        if (result.isConfirmed) window.close();
    });
});
</script>
@endpush
