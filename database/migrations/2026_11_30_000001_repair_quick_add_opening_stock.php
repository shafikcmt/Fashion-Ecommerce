<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Quick add recorded an "Opening stock" movement but left the variant stock at 0 (stock is guarded against
     * mass assignment). Restore the stock for variants that still have no stock and have never been ordered.
     */
    public function up(): void
    {
        $broken = DB::table('stock_movements')
            ->join('variants', 'variants.id', '=', 'stock_movements.variant_id')
            ->where('stock_movements.reason', 'Opening stock')
            ->where('variants.stock', 0)
            ->where('variants.reserved', 0)
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('order_items')->whereColumn('order_items.variant_id', 'variants.id'))
            ->groupBy('variants.id')
            ->select('variants.id', DB::raw('SUM(stock_movements.quantity) as quantity'))
            ->get();
        foreach ($broken as $row) {
            if ((int) $row->quantity > 0) {
                DB::table('variants')->where('id', $row->id)->update(['stock' => (int) $row->quantity]);
            }
        }
    }

    public function down(): void {}
};
