<?php

namespace App\Mcp\Tools;

use App\Changesets\RecordPolicy;
use App\Mcp\TokenAbility;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the record types and fields that propose-changes accepts, with their rules and limits.')]
#[IsReadOnly]
class ListEditableFields extends AbilityTool
{
    protected function ability(): TokenAbility
    {
        return TokenAbility::ProposeChanges;
    }

    public function handle(RecordPolicy $policy): ResponseFactory
    {
        return Response::structured([
            'max_records_per_changeset' => config('changesets.max_items'),
            'records' => array_map(
                fn (array $record) => ['key' => $record['key'], 'fields' => $record['fields']],
                $policy->records(),
            ),
        ]);
    }
}
