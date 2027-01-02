<?php

namespace App\Mcp\Servers;

use App\Mcp\Prompts\ReviewReorderPoints;
use App\Mcp\Tools\GetChangeset;
use App\Mcp\Tools\ListEditableFields;
use App\Mcp\Tools\ProposeChanges;
use App\Mcp\Tools\SearchProducts;
use App\Mcp\Tools\WithdrawChangeset;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Catalog')]
#[Version('0.1.0')]
#[Instructions(<<<'TEXT'
    You can read the catalog and propose changes to it. You cannot apply changes: a person reviews each change set.
    Group related edits in one change set, because it is approved or rejected as a whole.
    If a change set comes back stale, the data moved after you read it: read it again and propose again.
    If it comes back expired, nobody reviewed it in time: read the data again and propose it again if it is still needed.
    If you find a mistake in a pending change set, withdraw it before you propose a corrected one.
    TEXT)]
class CatalogServer extends Server
{
    protected array $tools = [
        SearchProducts::class,
        ListEditableFields::class,
        ProposeChanges::class,
        GetChangeset::class,
        WithdrawChangeset::class,
    ];

    protected array $prompts = [
        ReviewReorderPoints::class,
    ];
}
