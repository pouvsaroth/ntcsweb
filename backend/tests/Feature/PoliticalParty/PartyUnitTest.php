<?php

declare(strict_types=1);

namespace Tests\Feature\PoliticalParty;

use App\Models\PartyUnit;
use App\Support\Authorization\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasAcademicAdmin;
use Tests\TestCase;

/** Political Party > Party Structure: the boxes of the party's chart. */
class PartyUnitTest extends TestCase
{
    use HasAcademicAdmin, RefreshDatabase;

    private const ALL = [Permissions::PARTY_STRUCTURE_VIEW, Permissions::PARTY_STRUCTURE_CREATE, Permissions::PARTY_STRUCTURE_UPDATE, Permissions::PARTY_STRUCTURE_DELETE];

    private function box(array $overrides = [])
    {
        return $this->postJson('/api/v1/party-units', ['name_km' => 'ប្រធាន', 'name_en' => 'President', 'kind' => 'person', 'placement' => 'below', ...$overrides]);
    }

    public function test_the_sample_fills_an_empty_structure_once(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);

        $units = collect($this->postJson('/api/v1/party-units/sample')->assertCreated()->json('data'));

        $this->assertCount(16, $units);
        $congress = $units->firstWhere('name_en', 'Congress');
        $this->assertNull($congress['parent_id']);
        $president = $units->firstWhere('name_en', 'President');
        $this->assertSame($congress['id'], $president['parent_id']);
        $this->assertSame('side', $units->firstWhere('name_en', 'Senior Supreme Advisor')['placement']);

        $committees = $units->first(fn ($u) => $u['per_branch']);
        $this->assertTrue($committees['in_branch']);
        $this->assertSame(6, $units->where('kind', 'department')->count());
        $this->assertFalse($units->firstWhere('kind', 'department')['in_branch']);

        $this->postJson('/api/v1/party-units/sample')->assertUnprocessable();
    }

    public function test_boxes_under_a_per_branch_box_are_in_branch(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);

        $committee = $this->box(['name_km' => 'គណៈកម្មាធិការ', 'kind' => 'body', 'per_branch' => true])->assertCreated()->json('data.id');
        $chair = $this->box(['parent_id' => $committee])->assertCreated()->json('data');

        $this->assertTrue(collect($chair['units'])->firstWhere('id', $chair['id'])['in_branch']);
    }

    public function test_a_box_cannot_go_under_itself_or_its_own_boxes(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);

        $top = $this->box(['kind' => 'body', 'name_km' => 'សមាជ'])->json('data.id');
        $child = $this->box(['parent_id' => $top])->json('data.id');

        $this->putJson("/api/v1/party-units/{$top}", ['name_km' => 'សមាជ', 'kind' => 'body', 'placement' => 'below', 'parent_id' => $child])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->putJson("/api/v1/party-units/{$top}", ['name_km' => 'សមាជ', 'kind' => 'body', 'placement' => 'below', 'parent_id' => $top])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');

        // The top box is always drawn below (nothing to sit beside).
        $this->putJson("/api/v1/party-units/{$top}", ['name_km' => 'សមាជ', 'kind' => 'body', 'placement' => 'side'])->assertOk();
        $this->assertSame('below', PartyUnit::query()->find($top)->placement);
    }

    public function test_a_box_with_boxes_under_it_cannot_be_deleted(): void
    {
        $this->actingAsAdminWithPermissions(self::ALL);

        $top = $this->box(['kind' => 'body'])->json('data.id');
        $child = $this->box(['parent_id' => $top])->json('data.id');

        $this->deleteJson("/api/v1/party-units/{$top}")->assertUnprocessable();
        $this->deleteJson("/api/v1/party-units/{$child}")->assertNoContent();
        $this->deleteJson("/api/v1/party-units/{$top}")->assertNoContent();
        $this->assertSame(0, PartyUnit::query()->count());
    }

    public function test_each_action_needs_its_permission(): void
    {
        $this->actingAsAdminWithPermissions([Permissions::PARTY_STRUCTURE_VIEW]);

        $this->getJson('/api/v1/party-units')->assertOk();
        $this->box()->assertForbidden();
        $this->postJson('/api/v1/party-units/sample')->assertForbidden();

        $unit = PartyUnit::query()->create(['name_km' => 'សមាជ', 'kind' => 'body']);
        $this->putJson("/api/v1/party-units/{$unit->id}", ['name_km' => 'x', 'kind' => 'body', 'placement' => 'below'])->assertForbidden();
        $this->deleteJson("/api/v1/party-units/{$unit->id}")->assertForbidden();

        $this->actingAsAdminWithPermissions([]);
        $this->getJson('/api/v1/party-units')->assertForbidden();
    }
}
