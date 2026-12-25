<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Look at low stock and propose better reorder points.')]
class ReviewReorderPoints extends Prompt
{
    public function handle(): Response
    {
        return Response::text(<<<'TEXT'
            Find active products whose stock is below their reorder point.
            For each one, judge whether the reorder point suits the supplier's lead time.
            Put the adjustments you recommend in one change set, and explain them in the reason.
            Then give me the review link. Say so if no change is needed.
            TEXT);
    }
}
