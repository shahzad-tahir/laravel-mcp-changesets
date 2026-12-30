<?php

namespace App\Mcp\Tools;

use App\Changesets\ChangesetRefused;
use App\Changesets\ProposeChangeset;
use App\Changesets\RecordPolicy;
use App\Mcp\ChangesetPresenter;
use App\Mcp\TokenAbility;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Propose edits to one or more records as a single change set. Nothing changes until a person approves it; the result includes the review link to give them. Call list-editable-fields first to see what is allowed.')]
#[IsDestructive(false)]
class ProposeChanges extends AbilityTool
{
    public function __construct(private RecordPolicy $policy) {}

    protected function ability(): TokenAbility
    {
        return TokenAbility::ProposeChanges;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'reason' => $schema->string()->max(500)->required()
                ->description('Why these changes are needed. The reviewer reads this first.'),
            'changes' => $schema->array()->min(1)->max(config('changesets.max_items'))->required()
                ->items($schema->object([
                    'type' => $schema->string()->enum(array_keys($this->policy->records()))->required(),
                    'key' => $schema->string()->required()->description('The SKU of a product, or the code of a supplier.'),
                    'fields' => $schema->object()->required()->description('New values by field name, for example {"price_cents": 1999}. Write dates with a time zone, such as 2027-01-15T18:00:00+05:00.'),
                ])),
        ];
    }

    public function handle(Request $request, ProposeChangeset $propose): Response|ResponseFactory
    {
        $input = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'changes' => ['required', 'list'],
            'changes.*.type' => ['required', 'string'],
            'changes.*.key' => ['required', 'string'],
            'changes.*.fields' => ['required', 'array'],
        ]);

        /** @var User $user */
        $user = $request->user();

        try {
            $changeset = $propose($user, $input['reason'], $input['changes'], via: $user->currentAccessToken()->name);
        } catch (ChangesetRefused $refusal) {
            return Response::error("Nothing was proposed. {$refusal->getMessage()}");
        }

        return Response::structured(ChangesetPresenter::toArray($changeset));
    }
}
