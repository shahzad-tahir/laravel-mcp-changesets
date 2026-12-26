<?php

namespace App\Mcp\Tools;

use App\Changesets\ChangesetRefused;
use App\Changesets\WithdrawChangeset as Withdraw;
use App\Mcp\ChangesetPresenter;
use App\Mcp\TokenAbility;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Withdraw a pending change set you proposed, for example because it has a mistake. Nobody can approve it afterwards. Applied changes cannot be withdrawn; a reviewer has to revert them.')]
#[IsDestructive(false)]
class WithdrawChangeset extends AbilityTool
{
    protected function ability(): TokenAbility
    {
        return TokenAbility::ProposeChanges;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required()->description('The id returned by propose-changes.'),
            'reason' => $schema->string()->max(500)->description('Why it is withdrawn. Kept in the history.'),
        ];
    }

    public function handle(Request $request, Withdraw $withdraw): Response|ResponseFactory
    {
        $input = $request->validate([
            'id' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $changeset = $withdraw($user, $input['id'], $input['reason'] ?? null);
        } catch (ChangesetRefused $refusal) {
            return Response::error("Nothing was withdrawn. {$refusal->getMessage()}");
        }

        return Response::structured(ChangesetPresenter::toArray($changeset));
    }
}
