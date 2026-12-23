<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\PartyStockMove;
use App\Models\Staff;
use App\Services\Party\PartyStockPdf;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Political Party > Gift stock: gifts received into stock and given out. */
class PartyStockTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private const ALL = [Permissions::PARTY_STOCK_VIEW, Permissions::PARTY_STOCK_RECEIVE, Permissions::PARTY_STOCK_ISSUE, Permissions::PARTY_STOCK_MANAGE];

    private function item(string $name, string $unit): int
    {
        return $this->postJson('/api/v1/party-stock/items', ['name' => $name, 'unit' => $unit])->assertCreated()->json('data.id');
    }

    private function move(string $type, array $lines, array $extra = [])
    {
        return $this->postJson('/api/v1/party-stock/moves', [
            'type' => $type, 'moved_on' => '2026-12-20', 'person_name' => 'Mr. Sok',
            'lines' => array_map(fn (array $l) => ['party_stock_item_id' => $l[0], 'quantity' => $l[1]], $lines),
            ...$extra,
        ]);
    }

    /** @return array<string, float> item name => in stock */
    private function stock(): array
    {
        return collect($this->getJson('/api/v1/party-stock/items')->assertOk()->json('data'))->pluck('balance', 'name')->map(fn ($v) => (float) $v)->all();
    }

    public function test_adding_an_item_can_record_what_was_received_with_date_and_giver(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);

        $this->postJson('/api/v1/party-stock/items', [
            'name' => 'Sarong', 'unit' => 'piece', 'note' => 'From the opening day',
            'received_quantity' => 50, 'received_on' => '2026-12-20', 'received_from' => 'H.E. Sok',
        ])->assertCreated()->assertJsonPath('data.balance', 50);

        $move = PartyStockMove::query()->with('lines')->sole();
        $this->assertSame(['in', '2026-12-20', 'H.E. Sok', 'From the opening day'], [$move->type, $move->moved_on->toDateString(), $move->person_name, $move->note]);
        $this->assertEquals(50, $move->lines->sole()->quantity);

        // A quantity needs who gave it; no quantity, no receipt.
        $this->postJson('/api/v1/party-stock/items', ['name' => 'Rice', 'unit' => 'sack', 'received_quantity' => 5, 'received_on' => '2026-12-20'])
            ->assertUnprocessable()->assertJsonValidationErrors('received_from');
        $this->item('Soy sauce', 'bottle');
        $this->assertSame(1, PartyStockMove::query()->count());
    }

    public function test_recording_a_receipt_with_a_new_item_needs_the_receive_permission(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::PARTY_STOCK_VIEW, Permissions::PARTY_STOCK_MANAGE]);

        $this->postJson('/api/v1/party-stock/items', ['name' => 'Rice', 'unit' => 'sack', 'received_quantity' => 5, 'received_on' => '2026-12-20', 'received_from' => 'Mr. Sok'])
            ->assertForbidden();
        $this->item('Rice', 'sack');
    }

    public function test_gifts_received_add_to_the_stock_and_issues_take_from_it(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);
        $rice = $this->item('Rice', 'sack');
        $skirt = $this->item('Skirt', 'piece');

        $this->move('in', [[$rice, 50], [$skirt, 100]])->assertCreated();
        $this->move('in', [[$rice, 10]], ['moved_on' => '2026-12-21'])->assertCreated();
        $person = Staff::factory()->create(['first_name' => 'Dara', 'last_name' => 'Chan']);
        $this->move('out', [[$rice, 12.5], [$skirt, 30]], ['staff_id' => $person->id, 'person_name' => null, 'purpose' => 'Flood help', 'moved_on' => '2026-12-22'])
            ->assertCreated()->assertJsonPath('data.person_name', 'Dara Chan')->assertJsonPath('data.purpose', 'Flood help');

        $this->assertEquals(['Rice' => 47.5, 'Skirt' => 70], $this->stock());

        // The stock card: oldest first, the stock after each.
        $card = $this->getJson("/api/v1/party-stock/items/{$rice}/card")->assertOk()->json('data.rows');
        $this->assertEquals([[50, null, 50], [10, null, 60], [null, 12.5, 47.5]], array_map(fn ($r) => [$r['in'], $r['out'], $r['balance']], $card));
        $this->assertSame('Dara Chan', $card[2]['person']);

        // Filters: only the issues, only to Dara.
        $this->assertCount(1, $this->getJson('/api/v1/party-stock/moves?type=out')->json('data'));
        $this->assertCount(1, $this->getJson("/api/v1/party-stock/moves?staff_id={$person->id}")->json('data'));
        $this->assertCount(2, $this->getJson("/api/v1/party-stock/moves?item_id={$skirt}&date_from=2026-12-20")->json('data'));
        $this->assertCount(1, $this->getJson('/api/v1/party-stock/moves?search=flood')->json('data'));
    }

    public function test_an_issue_can_never_take_more_than_is_in_stock(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);
        $rice = $this->item('Rice', 'sack');
        $this->move('in', [[$rice, 5]])->assertCreated();

        $this->move('out', [[$rice, 6]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        // The same item on two lines counts together.
        $this->move('out', [[$rice, 3], [$rice, 3]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->move('out', [[$rice, 5]])->assertCreated();
        $this->assertEquals(['Rice' => 0], $this->stock());
    }

    public function test_a_receipt_already_given_out_cannot_be_deleted_and_an_item_with_movements_cannot_be_deleted(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);
        $rice = $this->item('Rice', 'sack');
        $in = $this->move('in', [[$rice, 5]])->json('data.id');
        $out = $this->move('out', [[$rice, 4]])->json('data.id');

        $this->deleteJson("/api/v1/party-stock/moves/{$in}")->assertUnprocessable()->assertJsonValidationErrors('move');
        $this->deleteJson("/api/v1/party-stock/items/{$rice}")->assertUnprocessable()->assertJsonValidationErrors('item');
        $this->deleteJson("/api/v1/party-stock/moves/{$out}")->assertNoContent();
        $this->deleteJson("/api/v1/party-stock/moves/{$in}")->assertNoContent();
        $this->deleteJson("/api/v1/party-stock/items/{$rice}")->assertNoContent();
    }

    public function test_receiving_and_issuing_each_need_their_own_permission(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::PARTY_STOCK_VIEW, Permissions::PARTY_STOCK_RECEIVE]);
        $this->postJson('/api/v1/party-stock/items', ['name' => 'Rice', 'unit' => 'sack'])->assertForbidden();
        $this->getJson('/api/v1/party-stock/items')->assertOk();
        $this->getJson('/api/v1/party-stock/people')->assertOk();
    }

    public function test_an_issue_needs_the_issue_permission(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);
        $rice = $this->item('Rice', 'sack');
        $this->move('in', [[$rice, 5]])->assertCreated();

        $this->actingAsAdminWithPermissions([Permissions::PARTY_STOCK_VIEW, Permissions::PARTY_STOCK_RECEIVE]);
        $this->move('out', [[$rice, 1]])->assertForbidden();
        $this->move('in', [[$rice, 1]])->assertCreated();
    }

    public function test_the_pdfs(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);
        $rice = $this->item('Rice', 'sack');
        $sauce = $this->item('Soy sauce', 'bottle');
        $this->move('in', [[$rice, 50], [$sauce, 24]])->assertCreated();
        $this->move('out', [[$rice, 2], [$sauce, 6]], ['person_name' => 'Ms. Srey', 'person_place' => 'Samrong village', 'purpose' => 'Visit'])->assertCreated();

        $pdf = app(PartyStockPdf::class);
        $items = $this->getJson('/api/v1/party-stock/items')->json('data');
        $stock = $pdf->stockHtml($items);
        $this->assertStringContainsString('Soy sauce', $stock);
        $this->assertStringContainsString('<strong>48</strong>', $stock);

        $moves = PartyStockMove::query()->with(['lines.item', 'staff'])->where('type', 'out')->get();
        $html = $pdf->movesHtml($moves, ['type' => 'out']);
        $this->assertStringContainsString(__('party_stock.issued_title'), $html);
        $this->assertStringContainsString('Ms. Srey', $html);
        $this->assertStringContainsString('Samrong village', $html);
        $this->assertStringNotContainsString('Mr. Sok', $html); // the receipt is not an issue

        if (file_exists(config('services.browsershot.chrome_path') ?: '/usr/bin/chromium')) {
            foreach (['/api/v1/party-stock/items/pdf', '/api/v1/party-stock/moves/pdf?type=out'] as $url) {
                $this->assertStringStartsWith('%PDF-', $this->get($url)->assertOk()->getContent());
            }
        }
    }
}
