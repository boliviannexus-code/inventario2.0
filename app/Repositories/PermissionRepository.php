<?php

namespace App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Permission;

class PermissionRepository
{
    public function paginate(int $perPage = 20): LengthAwarePaginator
    {
        return Permission::query()
            ->latest()
            ->paginate($perPage);
    }

    public function allGroupedByModule(string $guard = 'web'): Collection
    {
        return Permission::query()
            ->where('guard_name', $guard)
            ->orderBy('name')
            ->get()
            ->groupBy(fn (Permission $permission): string => str($permission->name)->before('.')->toString())
            ->sortKeysUsing(fn (string $first, string $second): int => strcasecmp(
                permission_module_label($first),
                permission_module_label($second),
            ));
    }

    public function create(array $data): Permission
    {
        return Permission::create($data);
    }

    public function update(Permission $permission, array $data): Permission
    {
        $permission->update($data);

        return $permission->refresh();
    }

    public function delete(Permission $permission): bool
    {
        return (bool) $permission->delete();
    }
}
