@php
    $selectedPermissions = collect(old('permissions', isset($role) ? $role->permissions->pluck('name')->all() : []));
    $requiredPermissions = in_array($role->name ?? null, \App\Services\RoleService::ADMIN_ROLES, true)
        ? \App\Services\RoleService::REQUIRED_ADMIN_PERMISSIONS : [];
    $selectedPermissions = $selectedPermissions->merge($requiredPermissions)->unique();
    $permissionMatrixId = 'permission-matrix-'.($role->id ?? 'new');
    $totalPermissions = $permissionGroups->flatten()->count();
@endphp

<input type="hidden" name="permissions_submitted" value="1">
<section class="permission-matrix" data-permission-matrix aria-labelledby="{{ $permissionMatrixId }}-title">
    <div class="permission-matrix-heading">
        <div>
            <span class="permission-matrix-eyebrow">Mapa de acceso</span>
            <h3 class="permission-matrix-title" id="{{ $permissionMatrixId }}-title">Permisos del rol</h3>
            <p class="permission-matrix-copy">Activa solamente lo que este rol necesita para realizar su trabajo.</p>
        </div>
        <div class="permission-matrix-total" aria-live="polite">
            <strong data-permission-selected-count>{{ $selectedPermissions->count() }}</strong>
            <span>de {{ $totalPermissions }} activos</span>
        </div>
    </div>

    @if (($copyRoles ?? collect())->isNotEmpty())
        <div class="card bg-light-subtle border mb-3">
            <div class="card-body py-3">
                <div class="row g-2 align-items-end">
                    <div class="col-md">
                        <label class="form-label mb-1" for="{{ $permissionMatrixId }}-copy-role">Copiar permisos de otro rol</label>
                        <select class="form-select" id="{{ $permissionMatrixId }}-copy-role" data-permission-copy-role>
                            <option value="">Selecciona un rol de referencia</option>
                            @foreach ($copyRoles as $copyRole)
                                <option value="{{ $copyRole->id }}" data-permissions="{{ $copyRole->permissions->pluck('name')->values()->toJson() }}">{{ role_label($copyRole->name) }} ({{ $copyRole->permissions->count() }} {{ $copyRole->permissions->count() === 1 ? 'permiso' : 'permisos' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-auto">
                        <button class="btn btn-outline-primary w-100" type="button" data-permission-copy-button><i class="ti ti-copy me-1" aria-hidden="true"></i>Copiar configuración</button>
                    </div>
                </div>
                <div class="form-text" role="status" data-permission-copy-status>Podrás revisar la selección antes de guardar.</div>
            </div>
        </div>
    @endif

    <div class="permission-matrix-toolbar">
        <div class="permission-search">
            <i class="ti ti-search" aria-hidden="true"></i>
            <label class="visually-hidden" for="{{ $permissionMatrixId }}-search">Buscar permisos</label>
            <input
                class="form-control"
                id="{{ $permissionMatrixId }}-search"
                type="search"
                placeholder="Buscar opción del menú, módulo o acción..."
                autocomplete="off"
                data-permission-search
            >
        </div>
        <div class="permission-toolbar-actions" aria-label="Acciones masivas">
            <button class="btn btn-outline-primary btn-sm" type="button" data-permission-select-visible>
                <i class="ti ti-checks me-1" aria-hidden="true"></i>Activar visibles
            </button>
            <button class="btn btn-outline-secondary btn-sm" type="button" data-permission-clear>
                Limpiar selección
            </button>
        </div>
    </div>

    <p class="permission-search-empty d-none" data-permission-empty role="status">
        <i class="ti ti-search-off" aria-hidden="true"></i>
        No encontramos permisos con esa búsqueda.
    </p>

    @if ($requiredPermissions)
        <p class="text-secondary mx-3 mt-3">Este rol debe conservar «Roles: Ver», «Roles: Editar» y «Roles: Asignar permisos» para mantener la administración de accesos.</p>
    @endif

    <div class="permission-module-list">
        @foreach ($permissionGroups as $module => $permissions)
            @php
                $moduleSlug = str($module)->slug().'-'.$loop->index;
                $modulePanelId = "{$permissionMatrixId}-{$moduleSlug}";
                $moduleSelected = $permissions->whereIn('name', $selectedPermissions)->count();
            @endphp
            <article
                class="permission-module"
                data-permission-module
                data-search-text="{{ str(permission_module_label($module).' '.$module.' '.\App\Support\PermissionCatalog::menuLabel($module))->lower() }}"
            >
                <div class="permission-module-header">
                    <button
                        class="permission-module-toggle"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#{{ $modulePanelId }}"
                        aria-expanded="{{ $moduleSelected > 0 ? 'true' : 'false' }}"
                        aria-controls="{{ $modulePanelId }}"
                    >
                        <span class="permission-module-icon"><i class="ti ti-shield-check" aria-hidden="true"></i></span>
                        <span class="permission-module-name">
                            <strong>{{ permission_module_label($module) }}</strong>
                            <small>{{ \App\Support\PermissionCatalog::menuLabel($module) }}</small>
                            <small><span data-module-selected-count>{{ $moduleSelected }}</span> de {{ $permissions->count() }} activos</small>
                        </span>
                        <i class="ti ti-chevron-down permission-module-chevron" aria-hidden="true"></i>
                    </button>
                    <button class="btn btn-ghost-primary btn-sm permission-module-select" type="button" data-permission-select-module>
                        Activar todos
                    </button>
                </div>

                <div class="collapse {{ $moduleSelected > 0 ? 'show' : '' }}" id="{{ $modulePanelId }}" data-permission-module-panel>
                    <div class="permission-options">
                        @foreach ($permissions as $permission)
                            @php($action = str($permission->name)->after('.')->toString())
                            @if (in_array($permission->name, $requiredPermissions, true))
                                <input type="hidden" name="permissions[]" value="{{ $permission->name }}">
                            @endif
                            <label
                                class="permission-option"
                                for="{{ $permissionMatrixId }}-permission-{{ $permission->id }}"
                                data-permission-option
                                data-search-text="{{ str(permission_label($permission->name).' '.$permission->name.' '.\App\Support\PermissionCatalog::menuLabel($permission->name))->lower() }}"
                            >
                                <input
                                    class="form-check-input"
                                    id="{{ $permissionMatrixId }}-permission-{{ $permission->id }}"
                                    name="permissions[]"
                                    type="checkbox"
                                    value="{{ $permission->name }}"
                                    aria-label="{{ permission_label($permission->name) }}"
                                    data-permission-checkbox
                                    @disabled(in_array($permission->name, $requiredPermissions, true))
                                    @checked($selectedPermissions->contains($permission->name))
                                >
                                <span class="permission-option-content">
                                    <span class="permission-option-title">{{ permission_action_label($action) }}</span>
                                    <span class="permission-option-description">{{ permission_action_description($action, $permission->name) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </article>
        @endforeach
    </div>

    <div class="invalid-feedback d-block" data-error-for="permissions" role="alert">{{ ($errors ?? null)?->first('permissions') }}</div>
</section>
