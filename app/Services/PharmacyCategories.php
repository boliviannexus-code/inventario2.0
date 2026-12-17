<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Facades\DB;

class PharmacyCategories
{
    public function initialize(?int $companyId): void
    {
        $groups = json_decode(file_get_contents(database_path('pharmacy-categories.json')), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($companyId, $groups) {
            $existing = Category::withTrashed()->where('company_id', $companyId)->get()->keyBy('name');
            $rows = [];
            $now = now();
            foreach ($groups as $name => $children) {
                $parent = $existing->get($name) ?? Category::create([
                    'company_id' => $companyId, 'name' => $name, 'active' => true,
                ]);
                if ($parent->trashed()) {
                    continue;
                }
                foreach ($children as $child) {
                    if (! $existing->has($child)) {
                        $rows[] = [
                            'company_id' => $companyId, 'parent_id' => $parent->id, 'name' => $child,
                            'active' => true, 'created_at' => $now, 'updated_at' => $now,
                        ];
                    }
                }
            }
            Category::insertOrIgnore($rows);
        });
    }
}
