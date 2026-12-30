<?php

namespace App\Mcp\Tools;

use App\Mcp\TokenAbility;
use App\Models\Product;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search the product catalog by SKU or name. Prices are integers in cents. Returns at most 50 products, ordered by SKU.')]
#[IsReadOnly]
class SearchProducts extends AbilityTool
{
    private const LIMIT = 50;

    protected function ability(): TokenAbility
    {
        return TokenAbility::ReadCatalog;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Part of a SKU or a name. Leave out to list everything.'),
            'below_reorder_point' => $schema->boolean()->description('Only products whose stock is below their reorder point.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $input = $request->validate([
            'query' => ['nullable', 'string', 'max:100'],
            'below_reorder_point' => ['nullable', 'boolean'],
        ]);

        $products = Product::query()
            ->with('supplier')
            ->when($input['query'] ?? null, function ($query, string $term) {
                // SQLite has no default escape character and PostgreSQL's LIKE is case-sensitive.
                $pattern = '%'.preg_replace('/[!%_]/', '!$0', mb_strtolower($term)).'%';

                $query->whereRaw("(lower(sku) like ? escape '!' or lower(name) like ? escape '!')", [$pattern, $pattern]);
            })
            ->when($input['below_reorder_point'] ?? false, fn ($query) => $query
                ->whereColumn('stock', '<', 'reorder_point'))
            ->orderBy('sku')
            ->limit(self::LIMIT + 1)
            ->get();

        return Response::structured([
            'products' => $products->take(self::LIMIT)->map(fn (Product $product) => [
                ...$product->only(['sku', 'name', 'price_cents', 'stock', 'reorder_point', 'is_active']),
                'sale_ends_at' => $product->sale_ends_at?->toAtomString(),
                'supplier' => $product->supplier->only(['code', 'name', 'lead_time_days', 'min_order_value']),
            ])->values()->all(),
            'has_more' => $products->count() > self::LIMIT,
        ]);
    }
}
