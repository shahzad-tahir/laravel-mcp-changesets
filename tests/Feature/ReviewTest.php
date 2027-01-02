<?php

namespace Tests\Feature;

use App\Changesets\ChangesetStatus;
use App\Changesets\ProposeChangeset;
use App\Models\Changeset;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    private User $reviewer;

    private Product $product;

    private Supplier $supplier;

    private Changeset $changeset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operator = User::factory()->create();
        $this->reviewer = User::factory()->reviewer()->create();
        $this->supplier = Supplier::factory()->create(['code' => 'S-1', 'lead_time_days' => 14]);
        $this->product = Product::factory()->for($this->supplier)->create(['sku' => 'A-1', 'price_cents' => 1000, 'is_active' => true]);

        $this->changeset = app(ProposeChangeset::class)($this->operator, 'Costs went up', [
            ['type' => 'supplier', 'key' => 'S-1', 'fields' => ['lead_time_days' => 21]],
            ['type' => 'product', 'key' => 'A-1', 'fields' => ['price_cents' => 1100, 'is_active' => false]],
        ]);
    }

    private function act(string $action, ?User $user = null, array $input = [])
    {
        return $this->actingAs($user ?? $this->reviewer)->post(route("changesets.{$action}", $this->changeset), $input);
    }

    private function assertCatalog(int $price, bool $active, int $leadTime): void
    {
        $this->assertSame([$price, $active], array_values($this->product->refresh()->only(['price_cents', 'is_active'])));
        $this->assertSame($leadTime, $this->supplier->refresh()->lead_time_days);
    }

    private function assertStatus(ChangesetStatus $status): void
    {
        $this->assertSame($status, $this->changeset->refresh()->status);
    }

    public function test_approving_applies_every_change_and_reverting_puts_them_back(): void
    {
        $this->act('approve')->assertSessionHasNoErrors();
        $this->assertCatalog(1100, false, 21);

        $this->act('revert')->assertSessionHasNoErrors();
        $this->assertCatalog(1000, true, 14);

        $this->assertStatus(ChangesetStatus::Reverted);
        $this->assertSame(['proposed', 'applied', 'reverted'], $this->changeset->events()->pluck('event')->all());
    }

    public function test_one_moved_record_makes_the_whole_set_stale(): void
    {
        $this->supplier->update(['lead_time_days' => 10]);

        $this->act('approve');

        $this->assertStatus(ChangesetStatus::Stale);
        $this->assertCatalog(1000, true, 10);
        $this->get(route('changesets.show', $this->changeset))->assertSee('supplier S-1: lead_time_days is now 10, not 14.');
    }

    public function test_the_review_page_warns_about_everything_that_moved(): void
    {
        $show = route('changesets.show', $this->changeset);
        $warning = 'The data has moved since this was proposed.';

        $this->product->update(['stock' => 1]);
        $this->actingAs($this->reviewer)->get($show)->assertDontSee($warning);

        $this->product->update(['price_cents' => 1050]);
        $this->supplier->update(['lead_time_days' => 10]);
        $this->get($show)
            ->assertSee($warning)
            ->assertSee('product A-1: price_cents is now 1050, not 1000.')
            ->assertSee('supplier S-1: lead_time_days is now 10, not 14.');

        $this->product->delete();
        $this->get($show)->assertSee('product A-1 no longer exists.');

        // Looking at the page decides nothing, and a closed set has nothing left to warn about.
        $this->assertStatus(ChangesetStatus::Pending);
        $this->act('reject');
        $this->get($show)->assertDontSee($warning);
    }

    public function test_an_edit_to_a_field_outside_the_diff_does_not_get_in_the_way(): void
    {
        $this->product->update(['stock' => 1]);

        $this->act('approve');

        $this->assertStatus(ChangesetStatus::Applied);
        $this->assertSame(1, $this->product->refresh()->stock);
    }

    public function test_a_deleted_record_makes_the_set_stale(): void
    {
        $this->product->delete();

        $this->act('approve');

        $this->assertStatus(ChangesetStatus::Stale);
        $this->assertSame(14, $this->supplier->refresh()->lead_time_days);
    }

    public function test_a_policy_tightened_after_the_proposal_still_counts(): void
    {
        config(['changesets.records.product.fields.price_cents.max_change_percent' => 5]);

        $this->act('approve');

        $this->assertStatus(ChangesetStatus::Stale);
        $this->assertCatalog(1000, true, 14);
    }

    public function test_reverting_never_overwrites_a_later_edit(): void
    {
        $this->act('approve');
        $this->product->update(['price_cents' => 1150]);

        $this->act('revert')->assertSessionHasErrors();

        $this->assertStatus(ChangesetStatus::Applied);
        $this->assertCatalog(1150, false, 21);
    }

    public function test_an_expired_set_cannot_be_applied(): void
    {
        $this->travel(2)->days();

        $this->act('approve');

        $this->assertStatus(ChangesetStatus::Expired);
        $this->assertCatalog(1000, true, 14);
    }

    public function test_a_set_nobody_reviewed_in_time_shows_as_expired(): void
    {
        $show = route('changesets.show', $this->changeset);
        $this->actingAs($this->reviewer)->get($show)->assertDontSee('has to be proposed again');

        $this->travel(2)->days();

        $this->get($show)->assertSee('has to be proposed again')->assertDontSee('Approve and apply');
        $this->get(route('changesets.index'))->assertSee('expired')->assertDontSee('pending');
    }

    public function test_the_waiting_list_holds_only_what_can_still_be_reviewed(): void
    {
        $waiting = route('changesets.index', ['waiting' => 1]);
        $propose = fn (string $reason, User $user) => app(ProposeChangeset::class)($user, $reason, [
            ['type' => 'product', 'key' => 'A-1', 'fields' => ['price_cents' => 1100]],
        ]);

        $this->travel(2)->days();
        $propose('Still open', $this->operator);
        $this->travel(1)->minute();
        $propose('Turned down', $this->operator)->update(['status' => ChangesetStatus::Rejected]);

        $this->actingAs($this->reviewer)->get($waiting)
            ->assertSee('Waiting for review (1)')
            ->assertSee('Still open')
            ->assertDontSee('Costs went up')
            ->assertDontSee('Turned down');
        $this->get(route('changesets.index'))->assertSee('Costs went up')->assertSee('Turned down');

        $this->actingAs(User::factory()->create())->get($waiting)
            ->assertSee('Waiting for review (0)')
            ->assertSee('Nothing is waiting for review.');
    }

    public function test_a_rejected_set_cannot_be_approved_afterwards(): void
    {
        $this->act('reject', input: ['note' => 'Wait for the new contract']);
        $this->act('approve')->assertSessionHasErrors();

        $this->assertStatus(ChangesetStatus::Rejected);
        $this->assertCatalog(1000, true, 14);
        $this->assertSame('Wait for the new contract', $this->changeset->events->last()->note);
    }

    public function test_only_a_reviewer_who_did_not_propose_it_can_review(): void
    {
        $this->act('approve', $this->operator)->assertForbidden();

        $this->operator->forceFill(['is_reviewer' => true])->save();
        $this->act('approve', $this->operator)->assertForbidden();
        $this->assertStatus(ChangesetStatus::Pending);

        config(['changesets.allow_self_review' => true]);
        $this->act('approve', $this->operator)->assertRedirect();
        $this->assertStatus(ChangesetStatus::Applied);
    }

    public function test_an_mcp_token_cannot_reach_the_review_routes(): void
    {
        $token = $this->reviewer->createToken('assistant')->plainTextToken;

        $this->withToken($token)->postJson(route('changesets.approve', $this->changeset))->assertUnauthorized();
        $this->assertStatus(ChangesetStatus::Pending);
    }

    public function test_people_see_their_own_sets_and_reviewers_see_all(): void
    {
        $show = route('changesets.show', $this->changeset);

        $this->get($show)->assertRedirect(route('login'));
        $this->actingAs($this->operator)->get($show)->assertOk()->assertDontSee('Approve and apply');
        $this->actingAs($this->reviewer)->get($show)->assertOk()->assertSee('Approve and apply');

        $this->get(route('changesets.index'))->assertOk()->assertSee('Costs went up');

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get($show)->assertNotFound();
        $this->actingAs($stranger)->get(route('changesets.index'))->assertOk()->assertDontSee('Costs went up');
    }

    public function test_text_from_an_assistant_is_escaped(): void
    {
        $this->changeset->update(['reason' => '<script>alert(1)</script>']);

        $this->actingAs($this->reviewer)->get(route('changesets.show', $this->changeset))
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_logging_in(): void
    {
        $this->post('/login', ['email' => $this->reviewer->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $this->reviewer->email, 'password' => 'password'])->assertRedirect(route('changesets.index'));
        $this->assertAuthenticatedAs($this->reviewer);
    }
}
