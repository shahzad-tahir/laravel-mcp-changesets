<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $sku
 * @property string $name
 * @property int $price_cents
 * @property int $stock
 * @property int $reorder_point
 * @property bool $is_active
 * @property Carbon|null $sale_ends_at
 * @property-read Supplier $supplier
 */
#[Fillable(['supplier_id', 'sku', 'name', 'price_cents', 'stock', 'reorder_point', 'is_active', 'sale_ends_at'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'stock' => 'integer',
            'reorder_point' => 'integer',
            'is_active' => 'boolean',
            'sale_ends_at' => 'datetime',
        ];
    }
}
