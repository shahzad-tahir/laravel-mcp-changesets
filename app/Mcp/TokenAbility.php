<?php

namespace App\Mcp;

/** There is deliberately no ability for approving: that is not something a token can do. */
enum TokenAbility: string
{
    case ReadCatalog = 'catalog:read';
    case ProposeChanges = 'changes:propose';
}
