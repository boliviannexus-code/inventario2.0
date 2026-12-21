<form method="POST" action="{{ route('roles.update', $role) }}" data-ajax-form data-refresh-url="{{ route('roles.index') }}" novalidate>
    @csrf
    @method('PUT')
    @include('roles.partials.form')
    <div class="permission-form-actions justify-content-end">
        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancelar</button>
        <button class="btn btn-primary" type="submit"><span class="spinner-border spinner-border-sm me-2 d-none" data-submit-spinner></span>Guardar cambios</button>
    </div>
</form>
