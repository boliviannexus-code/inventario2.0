import {Collapse} from 'bootstrap';

export function initPermissionMatrices(scope = document) {
    scope.querySelectorAll('[data-permission-matrix]').forEach((matrix) => {
        if (matrix.dataset.permissionMatrixInitialized === '1') {
            return;
        }

        const checkboxes = [...matrix.querySelectorAll('[data-permission-checkbox]')];
        const modules = [...matrix.querySelectorAll('[data-permission-module]')];
        const search = matrix.querySelector('[data-permission-search]');
        const empty = matrix.querySelector('[data-permission-empty]');
        const selectedCount = matrix.querySelector('[data-permission-selected-count]');
        const copyRole = matrix.querySelector('[data-permission-copy-role]');
        const copyButton = matrix.querySelector('[data-permission-copy-button]');
        const copyStatus = matrix.querySelector('[data-permission-copy-status]');
        const visibleOptions = () => checkboxes.filter((checkbox) => !checkbox.closest('[data-permission-option]')?.classList.contains('d-none'));

        const update = () => {
            if (selectedCount) {
                selectedCount.textContent = String(checkboxes.filter((checkbox) => checkbox.checked).length);
            }

            modules.forEach((module) => {
                const moduleCheckboxes = [...module.querySelectorAll('[data-permission-checkbox]')];
                const moduleCount = module.querySelector('[data-module-selected-count]');
                const moduleButton = module.querySelector('[data-permission-select-module]');
                const checked = moduleCheckboxes.filter((checkbox) => checkbox.checked).length;

                if (moduleCount) {
                    moduleCount.textContent = String(checked);
                }

                if (moduleButton) {
                    const allSelected = checked === moduleCheckboxes.length;
                    moduleButton.textContent = allSelected ? 'Desactivar todos' : 'Activar todos';
                    moduleButton.classList.toggle('btn-ghost-danger', allSelected);
                    moduleButton.classList.toggle('btn-ghost-primary', !allSelected);
                }
            });
        };

        const normalize = value => value.toLocaleLowerCase('es').normalize('NFD').replace(/\p{M}/gu, '');
        const filter = () => {
            const query = normalize(search?.value.trim() ?? '');
            let visibleModules = 0;

            modules.forEach((module) => {
                const options = [...module.querySelectorAll('[data-permission-option]')];
                const moduleMatches = normalize(module.dataset.searchText).includes(query);
                let visibleOptionCount = 0;

                options.forEach((option) => {
                    const matches = !query || moduleMatches || normalize(option.dataset.searchText).includes(query);
                    option.classList.toggle('d-none', !matches);
                    visibleOptionCount += matches ? 1 : 0;
                });

                const visible = visibleOptionCount > 0;
                module.classList.toggle('d-none', !visible);
                visibleModules += visible ? 1 : 0;

                if (query && visible) {
                    Collapse.getOrCreateInstance(module.querySelector('[data-permission-module-panel]'), { toggle: false }).show();
                }
            });

            empty?.classList.toggle('d-none', visibleModules > 0);
        };

        checkboxes.forEach((checkbox) => checkbox.addEventListener('change', update));
        search?.addEventListener('input', filter);
        search?.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });

        matrix.querySelector('[data-permission-select-visible]')?.addEventListener('click', () => {
            visibleOptions().forEach((checkbox) => {
                checkbox.checked = true;
            });
            update();
        });

        matrix.querySelector('[data-permission-clear]')?.addEventListener('click', () => {
            checkboxes.forEach((checkbox) => {
                if (!checkbox.disabled) checkbox.checked = false;
            });
            update();
        });

        copyButton?.addEventListener('click', () => {
            const option = copyRole?.selectedOptions[0];

            if (!option?.value) {
                copyRole?.focus();
                copyRole?.classList.add('is-invalid');
                if (copyStatus) copyStatus.textContent = 'Selecciona primero el rol que deseas copiar.';
                return;
            }

            copyRole.classList.remove('is-invalid');
            const copiedPermissions = new Set(JSON.parse(option.dataset.permissions ?? '[]'));
            checkboxes.forEach((checkbox) => {
                if (!checkbox.disabled) checkbox.checked = copiedPermissions.has(checkbox.value);
            });
            update();

            if (copyStatus) {
                copyStatus.textContent = `Se cargó la configuración de ${option.textContent.trim()}. Revisa la selección antes de guardar.`;
            }
        });

        copyRole?.addEventListener('change', () => {
            copyRole.classList.remove('is-invalid');
            if (copyStatus) copyStatus.textContent = 'Pulsa Copiar configuración para cargar estos permisos.';
        });

        modules.forEach((module) => {
            module.querySelector('[data-permission-select-module]')?.addEventListener('click', () => {
                const moduleCheckboxes = [...module.querySelectorAll('[data-permission-checkbox]')];
                const selectAll = moduleCheckboxes.some((checkbox) => !checkbox.checked);

                moduleCheckboxes.forEach((checkbox) => {
                    if (!checkbox.disabled) checkbox.checked = selectAll;
                });
                update();
            });
        });

        matrix.dataset.permissionMatrixInitialized = '1';
        update();
    });
}
