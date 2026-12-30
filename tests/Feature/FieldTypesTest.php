<?php

namespace Tests\Feature;

use App\Changesets\ChangesetRefused;
use App\Changesets\ChangesetStatus;
use App\Changesets\ProposeChangeset;
use App\Changesets\ReviewChangeset;
use App\Models\Changeset;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FieldTypesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');

        parent::tearDown();
    }

    /** @param  array<string, mixed>  $fields */
    private function propose(string $type, string $key, array $fields): Changeset
    {
        return app(ProposeChangeset::class)(User::factory()->create(), 'Because', [
            ['type' => $type, 'key' => $key, 'fields' => $fields],
        ])->refresh();
    }

    private function approve(Changeset $changeset): ChangesetStatus
    {
        return app(ReviewChangeset::class)->approve($changeset->id, User::factory()->reviewer()->create())->status;
    }

    private function revert(Changeset $changeset): ChangesetStatus
    {
        return app(ReviewChangeset::class)->revert($changeset->id, User::factory()->reviewer()->create())->status;
    }

    private function moveTo(string $timezone): void
    {
        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);
    }

    /** Make min_order_value or sale_ends_at behave like another kind of field. */
    private function editable(string $type, string $field, Model $model): void
    {
        config([
            "changesets.records.{$type}.model" => $model::class,
            "changesets.records.{$type}.fields.{$field}" => ['rules' => ['present', 'nullable']],
        ]);
    }

    #[DataProvider('amounts')]
    public function test_a_decimal_keeps_its_places(string|int|float $proposed, string $stored): void
    {
        $supplier = Supplier::factory()->create(['code' => 'S-1', 'min_order_value' => '100.00']);
        $changeset = $this->propose('supplier', 'S-1', ['min_order_value' => $proposed]);

        $this->assertSame(['min_order_value' => '100.00'], $changeset->items[0]->before);
        $this->assertSame(['min_order_value' => $stored], $changeset->items[0]->after);

        $this->assertSame(ChangesetStatus::Applied, $this->approve($changeset));
        $this->assertSame($stored, $supplier->refresh()->min_order_value);
        $this->assertSame(ChangesetStatus::Reverted, $this->revert($changeset));
        $this->assertSame('100.00', $supplier->refresh()->min_order_value);
    }

    public static function amounts(): array
    {
        return [['112.50', '112.50'], [112.5, '112.50'], [110, '110.00']];
    }

    public function test_the_limit_on_a_decimal_is_exact(): void
    {
        // As floats, 1.32 - 1.10 is a little more than 20% of 1.10.
        Supplier::factory()->create(['code' => 'S-1', 'min_order_value' => '1.10']);
        $this->assertSame('1.32', $this->propose('supplier', 'S-1', ['min_order_value' => '1.32'])->items[0]->after['min_order_value']);

        $this->expectException(ChangesetRefused::class);
        $this->expectExceptionMessage('at most 20%');
        $this->propose('supplier', 'S-1', ['min_order_value' => '1.33']);
    }

    public function test_a_date_with_an_offset_is_stored_as_the_same_moment(): void
    {
        $this->moveTo('America/New_York');
        $product = Product::factory()->create(['sku' => 'A-1', 'sale_ends_at' => null]);
        $changeset = $this->propose('product', 'A-1', ['sale_ends_at' => '2027-01-15T18:00:00+05:00']);

        $this->assertSame(['sale_ends_at' => '2027-01-15T08:00:00-05:00'], $changeset->items[0]->after);

        $this->assertSame(ChangesetStatus::Applied, $this->approve($changeset));
        $this->assertSame('2027-01-15T13:00:00+00:00', $product->refresh()->sale_ends_at?->utc()->toAtomString());
        $this->assertSame(ChangesetStatus::Reverted, $this->revert($changeset));
        $this->assertNull($product->refresh()->sale_ends_at);
    }

    public function test_the_same_moment_in_another_time_zone_is_not_a_change(): void
    {
        Product::factory()->create(['sku' => 'A-1', 'sale_ends_at' => '2027-01-15 13:00:00']);

        $this->expectException(ChangesetRefused::class);
        $this->expectExceptionMessage('already has these values');
        $this->propose('product', 'A-1', ['sale_ends_at' => '2027-01-15T18:00:00+05:00']);
    }

    public function test_a_moved_date_makes_the_set_stale(): void
    {
        $product = Product::factory()->create(['sku' => 'A-1', 'sale_ends_at' => '2027-01-15 13:00:00']);
        $changeset = $this->propose('product', 'A-1', ['sale_ends_at' => null]);
        $product->update(['sale_ends_at' => '2027-01-16 13:00:00']);

        $this->assertSame(
            ['product A-1: sale_ends_at is now "2027-01-16T13:00:00+00:00", not "2027-01-15T13:00:00+00:00".'],
            app(ReviewChangeset::class)->moved($changeset),
        );
        $this->assertSame(ChangesetStatus::Stale, $this->approve($changeset));
    }

    public function test_a_date_without_a_time_stays_on_its_day(): void
    {
        $this->moveTo('America/New_York');
        $this->editable('product', 'sale_ends_at', new ProductWithDate);
        Product::factory()->create(['sku' => 'A-1', 'sale_ends_at' => '2027-01-15']);
        $changeset = $this->propose('product', 'A-1', ['sale_ends_at' => '2027-02-01']);

        $this->assertSame(['sale_ends_at' => '2027-01-15'], $changeset->items[0]->before);
        $this->assertSame(['sale_ends_at' => '2027-02-01'], $changeset->items[0]->after);
        $this->assertSame(ChangesetStatus::Applied, $this->approve($changeset));
        $this->assertSame(ChangesetStatus::Reverted, $this->revert($changeset));
    }

    public function test_a_whole_float_is_not_mistaken_for_a_change(): void
    {
        $this->editable('supplier', 'min_order_value', new SupplierWithFloat);
        Supplier::factory()->create(['code' => 'S-1', 'min_order_value' => 100]);
        $changeset = $this->propose('supplier', 'S-1', ['min_order_value' => 112.5]);

        $this->assertSame(ChangesetStatus::Applied, $this->approve($changeset));
        $this->assertSame(ChangesetStatus::Reverted, $this->revert($changeset));
    }

    public function test_an_enum_is_stored_as_its_value(): void
    {
        $this->editable('product', 'name', new ProductWithEnum);
        Product::factory()->create(['sku' => 'A-1', 'name' => 'small']);
        $changeset = $this->propose('product', 'A-1', ['name' => 'large']);

        $this->assertSame(['name' => 'large'], $changeset->items[0]->after);
        $this->assertSame(ChangesetStatus::Applied, $this->approve($changeset));

        $this->expectException(ChangesetRefused::class);
        $this->propose('product', 'A-1', ['name' => 'huge']);
    }

    public function test_text_that_is_not_a_date_is_refused_even_without_a_date_rule(): void
    {
        $this->editable('product', 'sale_ends_at', new Product);
        Product::factory()->create(['sku' => 'A-1']);

        $this->expectException(ChangesetRefused::class);
        $this->expectExceptionMessage('sale_ends_at');
        $this->propose('product', 'A-1', ['sale_ends_at' => 'when it is over']);
    }

    public function test_a_field_that_cannot_be_compared_is_a_mistake_in_the_config(): void
    {
        $this->editable('product', 'name', new ProductWithList);
        Product::factory()->create(['sku' => 'A-1', 'name' => '[]']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('its cast returns array');
        $this->propose('product', 'A-1', ['name' => ['a']]);
    }
}

enum Size: string
{
    case Small = 'small';
    case Large = 'large';
}

class ProductWithDate extends Product
{
    protected $table = 'products';

    protected function casts(): array
    {
        return ['sale_ends_at' => 'date:Y-m-d'];
    }
}

class ProductWithEnum extends Product
{
    protected $table = 'products';

    protected function casts(): array
    {
        return ['name' => Size::class];
    }
}

class ProductWithList extends Product
{
    protected $table = 'products';

    protected function casts(): array
    {
        return ['name' => 'array'];
    }
}

class SupplierWithFloat extends Supplier
{
    protected $table = 'suppliers';

    protected function casts(): array
    {
        return ['min_order_value' => 'float'];
    }
}
