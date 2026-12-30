<?php

use App\Models\Product;
use App\Models\Supplier;

return [

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | How many records one change set may touch, and how long it stays open
    | for review before it has to be proposed again.
    |
    */

    'max_items' => (int) env('CHANGESETS_MAX_ITEMS', 25),

    'expires_after_minutes' => (int) env('CHANGESETS_EXPIRE_MINUTES', 1440),

    /*
    |--------------------------------------------------------------------------
    | Self review
    |--------------------------------------------------------------------------
    |
    | An assistant proposes with a person's token. When this is false, that
    | person cannot approve the change set: somebody else has to.
    |
    */

    'allow_self_review' => (bool) env('CHANGESETS_ALLOW_SELF_REVIEW', false),

    /*
    |--------------------------------------------------------------------------
    | Editable records
    |--------------------------------------------------------------------------
    |
    | Anything not listed here cannot be proposed. "key" is the public
    | identifier an assistant uses, so internal ids never leave the app.
    | "max_change_percent" caps how far a number may move in one change set.
    |
    */

    'records' => [

        'product' => [
            'model' => Product::class,
            'key' => 'sku',
            'fields' => [
                'name' => ['rules' => ['required', 'string', 'max:120']],
                'price_cents' => [
                    'rules' => ['required', 'integer:strict', 'min:1'],
                    'max_change_percent' => 20,
                ],
                'reorder_point' => ['rules' => ['required', 'integer:strict', 'between:0,10000']],
                'is_active' => ['rules' => ['required', 'boolean:strict']],
                'sale_ends_at' => ['rules' => ['present', 'nullable', 'date']],
            ],
        ],

        'supplier' => [
            'model' => Supplier::class,
            'key' => 'code',
            'fields' => [
                'lead_time_days' => ['rules' => ['required', 'integer:strict', 'between:1,180']],
                'min_order_value' => [
                    'rules' => ['required', 'decimal:0,2', 'min:0'],
                    'max_change_percent' => 20,
                ],
            ],
        ],

    ],

];
