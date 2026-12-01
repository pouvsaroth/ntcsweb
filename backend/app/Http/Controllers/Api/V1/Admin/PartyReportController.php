<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Admin\Concerns\HandlesPartyPeople;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Commune;
use App\Models\CommuneMember;
use App\Models\PartyReportSetting;
use App\Services\Party\PartyDocuments;
use App\Services\Party\PartySummary;
use App\Support\Authorization\Permissions;
use App\Support\Geography\Places;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Political Party > Candidates & Agents, Summary: the counts per place (see
 * PartySummary), and the party's official documents for a district (see
 * PartyDocuments). Reading and downloading follow commune-members.view,
 * changing the documents' heading commune-members.update. Political Party >
 * Dashboard has its own permission, party-dashboard.view.
 */
final class PartyReportController extends Controller
{
    use HandlesPartyPeople;

    public function summary(Request $request, PartySummary $summary): JsonResponse
    {
        $this->authorize('viewAny', CommuneMember::class);
        $year = $this->year($request);
        $picked = $request->validate(array_fill_keys(self::PLACE_FILTERS, ['nullable', 'integer']));

        return ApiResponse::success([
            'election_year' => $year,
            'place' => $this->pickedPlace($request),
            ...$summary->build($year, $picked),
        ]);
    }

    /** Candidates and agents by province, district and commune, with the years to pick from. */
    public function dashboard(Request $request, PartySummary $summary): JsonResponse
    {
        abort_unless((bool) $request->user()?->hasPermission(Permissions::PARTY_DASHBOARD_VIEW), 403);
        $picked = $request->validate(array_fill_keys(self::PLACE_FILTERS, ['nullable', 'integer']));
        $year = $this->year($request);

        return ApiResponse::success([
            'election_year' => $year,
            'years' => $this->electionYears(),
            'place' => $this->pickedPlace($request),
            ...$summary->charts($year, $picked),
        ]);
    }

    public function export(Request $request, PartyDocuments $documents): Response
    {
        $this->authorize('viewAny', CommuneMember::class);
        $data = $request->validate([
            'format' => ['required', Rule::in(PartyDocuments::FORMATS)],
            'document' => ['required', Rule::in(PartyDocuments::DOCUMENTS)],
            'district_id' => ['required', 'integer'],
            'commune_id' => ['nullable', 'integer'],
            // The communes ticked in the grid; none = the whole pick.
            'commune_ids' => ['nullable', 'array', 'max:200'],
            'commune_ids.*' => ['integer', 'distinct'],
            'papers' => ['nullable', 'boolean'],
        ]);
        $year = $this->year($request);

        $communeId = isset($data['commune_id']) ? (int) $data['commune_id'] : null;
        $ticked = array_map('intval', array_values($data['commune_ids'] ?? []));
        // Every ticked commune must be in the pick: one outside it is refused, never left out silently.
        $outside = $ticked !== [] && Commune::query()->whereKey($ticked)->where('district_id', $data['district_id'])
            ->when($communeId, fn ($q, $id) => $q->whereKey($id))->count() !== count($ticked);
        if ($outside) {
            throw ValidationException::withMessages(['commune_ids' => __('party.report.choosePlace')]);
        }
        // One ticked commune is the same as picking it.
        if (count($ticked) === 1) {
            [$communeId, $ticked] = [$ticked[0], []];
        }
        $place = $communeId === null ? Places::ancestry('district', (int) $data['district_id']) : Places::ancestry('commune', $communeId);
        if ($place === null || $place['district_id'] !== (int) $data['district_id']) {
            throw ValidationException::withMessages(['district_id' => __('party.report.choosePlace')]);
        }

        $sheets = $documents->sheets($year, [...$place, 'commune_ids' => $ticked], $data['document'], $request->boolean('papers'));
        if ($sheets === [] || ($data['format'] === 'png' && count($sheets) > 1)) {
            throw ValidationException::withMessages(['document' => __('party.report.oneImage')]);
        }

        [$body, $type] = match ($data['format']) {
            'xlsx' => [$documents->excel($sheets), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'pdf' => [$documents->pdf($sheets), 'application/pdf'],
            'png' => [$documents->image($sheets[0]), 'image/png'],
        };
        $names = Places::namer(collect([$place]))($place);
        $name = Str::slug("party {$data['document']} {$year} ".($names['commune'] ?? $names['district'])['name_latin']);

        return response($body, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => "attachment; filename=\"{$name}.{$data['format']}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function settings(): JsonResponse
    {
        $this->authorize('viewAny', CommuneMember::class);

        return $this->settingsRow(PartyReportSetting::current());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->hasPermission(Permissions::COMMUNE_MEMBERS_UPDATE), 403);
        $data = $request->validate([
            'party_name' => ['present', 'nullable', 'string', 'max:255'],
            'motto' => ['present', 'nullable', 'string', 'max:255'],
            'candidate_ref' => ['present', 'nullable', 'string', 'max:50'],
            'agent_ref' => ['present', 'nullable', 'string', 'max:50'],
            'approver_name' => ['present', 'nullable', 'string', 'max:255'],
        ]);
        $settings = PartyReportSetting::current();
        $settings->fill($data)->save();

        return $this->settingsRow($settings);
    }

    private function settingsRow(PartyReportSetting $settings): JsonResponse
    {
        return ApiResponse::success(collect(PartyReportSetting::FIELDS)->mapWithKeys(fn (string $field) => [$field => $settings->{$field}])->all());
    }
}
