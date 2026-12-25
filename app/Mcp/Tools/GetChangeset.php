<?php

namespace App\Mcp\Tools;

use App\Mcp\ChangesetPresenter;
use App\Mcp\TokenAbility;
use App\Models\Changeset;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Read the status, the diff and the history of a change set you proposed.')]
#[IsReadOnly]
class GetChangeset extends AbilityTool
{
    protected function ability(): TokenAbility
    {
        return TokenAbility::ProposeChanges;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()->required()->description('The id returned by propose-changes.')];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $input = $request->validate(['id' => ['required', 'string']]);

        /** @var User $user */
        $user = $request->user();

        $changeset = Changeset::query()->where('proposed_by', $user->id)->whereKey($input['id'])->first();

        return $changeset === null
            ? Response::error('You have not proposed a change set with this id.')
            : Response::structured(ChangesetPresenter::toArray($changeset));
    }
}
