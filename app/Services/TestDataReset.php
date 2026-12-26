<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

class TestDataReset
{
    public function run(int $companyId): void
    {
        DB::transaction(function () use ($companyId): void {
            $products = DB::table('products')->where('company_id', $companyId)->select('id');
            $branches = DB::table('branches')->where('company_id', $companyId)->select('id');
            $warehouses = DB::table('warehouses')->where('company_id', $companyId)->select('id');
            $purchases = DB::table('purchases')->whereIn('warehouse_id', $warehouses)->select('id');
            $sales = DB::table('sales')->whereIn('branch_id', $branches)->select('id');
            $registers = DB::table('cash_registers')->whereIn('branch_id', $branches)->select('id');

            DB::table('purchase_payments')->whereIn('purchase_id', $purchases)->delete();
            DB::table('sales')->whereIn('id', $sales)->delete();
            DB::table('cash_register_expenses')->whereIn('cash_register_id', $registers)->delete();
            DB::table('cash_registers')->whereIn('id', $registers)->delete();
            DB::table('inventory_movements')->whereIn('warehouse_id', $warehouses)->delete();
            DB::table('inventory_stock')->whereIn('warehouse_id', $warehouses)->delete();
            DB::table('purchases')->whereIn('id', $purchases)->delete();
            DB::table('product_batches')->whereIn('product_id', $products)->delete();
            DB::table('media')->where('model_type', (new Product)->getMorphClass())->whereIn('model_id', $products)->delete();
            DB::table('products')->where('company_id', $companyId)->delete();
            DB::table('medicine_groups')->where('company_id', $companyId)->delete();
        });
    }
}
