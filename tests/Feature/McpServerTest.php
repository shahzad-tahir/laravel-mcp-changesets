<?php

namespace Tests\Feature;

use App\Changesets\ChangesetStatus;
use App\Mcp\Servers\CatalogServer;
use App\Mcp\TokenAbility;
use App\Mcp\Tools\GetChangeset;
use App\Mcp\Tools\ListEditableFields;
use App\Mcp\Tools\ProposeChanges;
use App\Mcp\Tools\SearchProducts;
use App\Mcp\Tools\WithdrawChangeset;
use App\Models\Changeset;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Testing\PendingTestResponse;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use RefreshDatabase;

    private function as(User $user, TokenAbility ...$abilities): PendingTestResponse
    {
        $token = $user->createToken('test', array_column($abilities ?: TokenAbility::cases(), 'value'));

        return CatalogServer::actingAs($user->withAccessToken($token->accessToken));
    }

    /** @param  array<string, mixed>  $fields */
    private function change(string $sku, array $fields): array
    {
        return ['reason' => 'Because', 'changes' => [['type' => 'product', 'key' => $sku, 'fields' => $fields]]];
    }

    public function test_a_token_only_sees_the_tools_it_has_abilities_for(): void
    {
        $this->as(User::factory()->create(), TokenAbility::ReadCatalog)->tools()
            ->assertRegistered(SearchProducts::class)
            ->assertNotRegistered([ProposeChanges::class, GetChangeset::class, ListEditableFields::class, WithdrawChangeset::class]);
    }

    public function test_search_treats_wildcards_as_text_and_hides_supplier_contacts(): void
    {
        $product = Product::factory()->create(['sku' => 'LAMP_1']);
        Product::factory()->create(['sku' => 'LAMPX1']);

        $this->as(User::factory()->create())->tool(SearchProducts::class, ['query' => 'lamp_'])
            ->assertOk()
            ->assertStructuredContentCount(1, 'products')
            ->assertStructuredContentPath('products.0.sku', 'LAMP_1')
            ->assertDontSee($product->supplier->contact_email);
    }

    public function test_search_can_list_products_below_their_reorder_point(): void
    {
        Product::factory()->create(['sku' => 'LOW', 'stock' => 1, 'reorder_point' => 5]);
        Product::factory()->create(['sku' => 'FINE', 'stock' => 5, 'reorder_point' => 5]);

        $this->as(User::factory()->create())->tool(SearchProducts::class, ['below_reorder_point' => true])
            ->assertStructuredContentCount(1, 'products')
            ->assertStructuredContentPath('products.0.sku', 'LOW');
    }

    public function test_proposing_stores_a_diff_and_leaves_the_product_alone(): void
    {
        $product = Product::factory()->create(['sku' => 'A-1', 'price_cents' => 1000]);

        // reorder_point is unchanged, so it stays out of the diff.
        $this->as(User::factory()->create())
            ->tool(ProposeChanges::class, $this->change('A-1', ['price_cents' => 1100, 'reorder_point' => 20]))
            ->assertOk()
            ->assertStructuredContentPath('status', 'pending')
            ->assertStructuredContentPath('changes.0.before', ['price_cents' => 1000])
            ->assertStructuredContentPath('changes.0.after', ['price_cents' => 1100])
            ->assertStructuredContentPath('review_url', route('changesets.show', Changeset::sole()));

        $this->assertSame(1000, $product->refresh()->price_cents);
    }

    public function test_the_policy_refuses_what_it_does_not_allow(): void
    {
        Product::factory()->create(['sku' => 'A-1', 'price_cents' => 1000]);
        $user = User::factory()->create();

        $refusals = [
            'Not editable on product: stock' => ['stock' => 500],
            'at most 20%' => ['price_cents' => 1201],
            'must be an integer' => ['price_cents' => true],
            'already has these values' => ['price_cents' => 1000],
        ];

        foreach ($refusals as $message => $fields) {
            $this->as($user)->tool(ProposeChanges::class, $this->change('A-1', $fields))->assertHasErrors([$message]);
        }

        $this->as($user)->tool(ProposeChanges::class, $this->change('NOPE', ['price_cents' => 1]))->assertHasErrors(['does not exist']);
        $this->as($user)->tool(ProposeChanges::class, [
            'reason' => 'Because',
            'changes' => [['type' => 'user', 'key' => '1', 'fields' => ['is_reviewer' => true]]],
        ])->assertHasErrors(['Unknown record type']);

        $this->assertDatabaseEmpty('changesets');
    }

    public function test_one_bad_entry_refuses_the_whole_proposal(): void
    {
        Product::factory()->create(['sku' => 'A-1']);
        $good = ['type' => 'product', 'key' => 'A-1', 'fields' => ['price_cents' => 1100]];

        $this->as(User::factory()->create())
            ->tool(ProposeChanges::class, ['reason' => 'Because', 'changes' => [$good, $good]])
            ->assertHasErrors(['appears twice']);

        $this->assertDatabaseEmpty('changesets');
    }

    public function test_a_change_set_is_only_readable_by_the_person_it_was_proposed_for(): void
    {
        Product::factory()->create(['sku' => 'A-1']);
        $owner = User::factory()->create();
        $this->as($owner)->tool(ProposeChanges::class, $this->change('A-1', ['price_cents' => 1100]));
        $id = Changeset::sole()->id;

        $this->as($owner)->tool(GetChangeset::class, ['id' => $id])->assertStructuredContentPath('history.0.note', 'Token: test');
        $this->as(User::factory()->reviewer()->create())->tool(GetChangeset::class, ['id' => $id])->assertHasErrors();
    }

    public function test_an_assistant_is_told_when_nobody_reviewed_in_time(): void
    {
        Product::factory()->create(['sku' => 'A-1']);
        $owner = User::factory()->create();
        $this->as($owner)->tool(ProposeChanges::class, $this->change('A-1', ['price_cents' => 1100]));
        $id = Changeset::sole()->id;

        $this->travel(2)->days();

        $this->as($owner)->tool(GetChangeset::class, ['id' => $id])->assertStructuredContentPath('status', 'expired');
    }

    public function test_a_withdrawn_change_set_can_no_longer_be_approved(): void
    {
        $product = Product::factory()->create(['sku' => 'A-1', 'price_cents' => 1000]);
        $owner = User::factory()->create();
        $this->as($owner)->tool(ProposeChanges::class, $this->change('A-1', ['price_cents' => 1100]));
        $changeset = Changeset::sole();

        $this->as($owner)->tool(WithdrawChangeset::class, ['id' => $changeset->id, 'reason' => 'Wrong SKU'])
            ->assertOk()
            ->assertStructuredContentPath('status', 'withdrawn')
            ->assertStructuredContentPath('history.1.note', 'Wrong SKU');

        $this->actingAs(User::factory()->reviewer()->create())
            ->post(route('changesets.approve', $changeset))
            ->assertSessionHasErrors();
        $this->assertSame(1000, $product->refresh()->price_cents);
    }

    public function test_only_the_proposer_can_withdraw_and_only_while_pending(): void
    {
        $product = Product::factory()->create(['sku' => 'A-1', 'price_cents' => 1000]);
        $owner = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create();
        $this->as($owner)->tool(ProposeChanges::class, $this->change('A-1', ['price_cents' => 1100]));
        $changeset = Changeset::sole();

        $this->as($reviewer)->tool(WithdrawChangeset::class, ['id' => $changeset->id])->assertHasErrors(['have not proposed']);

        $this->actingAs($reviewer)->post(route('changesets.approve', $changeset))->assertSessionHasNoErrors();
        $this->as($owner)->tool(WithdrawChangeset::class, ['id' => $changeset->id])->assertHasErrors(['already applied']);

        $this->assertSame(ChangesetStatus::Applied, $changeset->refresh()->status);
        $this->assertSame(1100, $product->refresh()->price_cents);
    }

    public function test_the_http_endpoint_needs_a_live_token(): void
    {
        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'search-products', 'arguments' => (object) []]];

        $this->postJson('/mcp/catalog', $call)->assertUnauthorized();

        $this->artisan('mcp:token', ['email' => User::factory()->create()->email, '--read-only' => true])->assertSuccessful();
        $this->artisan('mcp:token', ['email' => 'nobody@example.com'])->assertFailed();
        $token = User::sole()->createToken('http', ['catalog:read'], now()->addDay())->plainTextToken;

        $this->withToken($token)->postJson('/mcp/catalog', $call)->assertOk()->assertJsonPath('result.structuredContent.products', []);

        $call['params'] = ['name' => 'propose-changes', 'arguments' => $this->change('A-1', ['price_cents' => 1])];
        $this->withToken($token)->postJson('/mcp/catalog', $call)->assertJsonStructure(['error']);

        $this->travel(2)->days();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/mcp/catalog', $call)->assertUnauthorized();
    }
}
