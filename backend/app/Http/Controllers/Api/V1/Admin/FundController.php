<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\FundEntryResource;
use App\Http\Resources\FundResource;
use App\Http\Responses\ApiResponse;
use App\Models\Fund;
use App\Models\FundProvider;
use App\Models\FundProviderDuty;
use App\Models\FundTransaction;
use App\Models\LookupValue;
use App\Models\Staff;
use App\Services\Fund\FundService;
use App\Support\Query\ApiQuery;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/**
 * Fund > Funds: pots of the school's money, each with a type and currency.
 * Money in / money out (date, from / paid to, remark) post to the ledger
 * through FundService; the statement lists them with the running balance.
 */
final class FundController extends Controller
{
    public function __construct(private readonly FundService $funds) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Fund::class);

        $query = $this->withTotals(Fund::query());

        $term = trim((string) $request->input('search', ''));
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'ILIKE', $like)->orWhere('fund_no', 'ILIKE', $like));
        }

        $funds = ApiQuery::for($query, $request)
            ->filterable(['status', 'currency', 'fund_type'])
            ->sortable(['fund_no', 'name', 'opened_on', 'created_at'], default: '-opened_on')
            ->paginate();

        return ApiResponse::success(FundResource::collection($funds));
    }

    /** Active funds and their money, per currency (never summed together). */
    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', Fund::class);

        $rows = $this->withTotals(Fund::query()->where('status', 'active'))->get();
        $summary = [];
        foreach (['USD', 'KHR'] as $currency) {
            $mine = $rows->where('currency', $currency);
            $summary[] = [
                'currency' => $currency,
                'funds' => $mine->count(),
                'total_in' => round($mine->sum(fn ($f) => (float) $f->total_in), 2),
                'total_out' => round($mine->sum(fn ($f) => (float) $f->total_out), 2),
                'balance' => round($mine->sum(fn ($f) => (float) $f->total_in - (float) $f->total_out), 2),
            ];
        }

        return ApiResponse::success($summary);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Fund::class);

        $data = $request->validate([
            ...$this->fundRules(true),
            'currency' => ['required', Rule::in(['USD', 'KHR'])],
            // Optional money already in the fund, on the start date.
            'opening_amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'cash_account_id' => ['required_with:opening_amount', 'nullable', 'integer', $this->cashAccountRule()],
            'party' => ['nullable', 'string', 'max:255'],
            'fund_provider_id' => ['nullable', 'integer', $this->providerRule()],
            'staff_id' => ['nullable', 'integer', 'prohibits:fund_provider_id', $this->staffRule()],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);
        $data = $this->withProvider($data);

        $opening = isset($data['opening_amount'])
            ? ['amount' => $data['opening_amount'], 'cash_account_id' => (int) $data['cash_account_id'], 'party' => $data['party'] ?? null, 'fund_provider_id' => $data['fund_provider_id'] ?? null, 'staff_id' => $data['staff_id'] ?? null, 'remark' => $data['remark'] ?? null]
            : null;
        $fund = $this->funds->create(collect($data)->only(['name', 'fund_type', 'currency', 'opened_on', 'target_amount', 'description'])->all(), $opening, $request->user());

        return ApiResponse::created($this->full($fund));
    }

    public function show(Fund $fund): JsonResponse
    {
        $this->authorize('view', $fund);

        return ApiResponse::success($this->full($fund));
    }

    /** Name, type, start date, goal, description, and active / closed (closing needs a zero balance). */
    public function update(Request $request, Fund $fund): JsonResponse
    {
        $this->authorize('update', $fund);

        $data = $request->validate([
            ...$this->fundRules(false),
            'status' => ['sometimes', Rule::in(Fund::STATUSES)],
        ]);

        if (($data['status'] ?? null) === 'closed' && abs($this->funds->balance($fund)) > 0.001) {
            throw ValidationException::withMessages(['status' => __('Spend or move the whole balance before closing the fund.')]);
        }
        if (isset($data['opened_on']) && $fund->entries()->where('transacted_on', '<', $data['opened_on'])->exists()) {
            throw ValidationException::withMessages(['opened_on' => __('There are entries before this date.')]);
        }

        $fund->update($data);

        return ApiResponse::success($this->full($fund));
    }

    public function destroy(Fund $fund): JsonResponse
    {
        $this->authorize('delete', $fund);

        if ($fund->entries()->exists()) {
            throw ValidationException::withMessages(['status' => __('This fund has money in or out. Remove them first, or close the fund.')]);
        }
        if (FundProviderDuty::query()->where('fund_id', $fund->id)->exists()) {
            throw ValidationException::withMessages(['status' => __('Duty providers give to this fund every month. Remove their duty first, or close the fund.')]);
        }
        $fund->delete();

        return ApiResponse::noContent();
    }

    /** Money in or money out, with its date, from / paid to, and remark. */
    public function record(Request $request, Fund $fund): JsonResponse
    {
        $this->authorize('record', $fund);

        $data = $request->validate([
            'type' => ['required', Rule::in(FundTransaction::TYPES)],
            // Money in may be 0 (filled in later); money out needs an amount (FundService::assertAmount).
            'amount' => ['required', 'numeric', $request->input('type') === FundTransaction::IN ? 'min:0' : 'gt:0', 'max:9999999999'],
            'transacted_on' => ['required', 'date'],
            'for_month' => ['nullable', 'date_format:Y-m'],
            'cash_account_id' => ['required', 'integer', $this->cashAccountRule()],
            'party' => ['nullable', 'string', 'max:255'],
            // Money in only: a provider from Fund > Providers, or a staff member from HRM > Staff.
            'fund_provider_id' => ['nullable', 'integer', 'prohibited_if:type,out', $this->providerRule()],
            'staff_id' => ['nullable', 'integer', 'prohibited_if:type,out', 'prohibits:fund_provider_id', $this->staffRule()],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        $entry = $this->funds->record($fund, $this->withProvider($data), $request->user());

        return ApiResponse::created(new FundEntryResource($entry->load(['cashAccount', 'creator'])));
    }

    /**
     * Copy: money in from several providers at once, each with its own
     * amount, pay date and For month. All are saved, or none.
     */
    public function recordMany(Request $request, Fund $fund): JsonResponse
    {
        $this->authorize('record', $fund);

        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            // 0 = given, amount not known yet: filled in later by editing the row.
            'entries.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'entries.*.transacted_on' => ['required', 'date'],
            'entries.*.for_month' => ['required', 'date_format:Y-m'],
            'entries.*.cash_account_id' => ['required', 'integer', $this->cashAccountRule()],
            'entries.*.party' => ['nullable', 'string', 'max:255'],
            'entries.*.fund_provider_id' => ['nullable', 'integer', $this->providerRule()],
            'entries.*.staff_id' => ['nullable', 'integer', 'prohibits:entries.*.fund_provider_id', $this->staffRule()],
            'entries.*.remark' => ['nullable', 'string', 'max:500'],
        ]);

        $rows = array_map(fn (array $row) => $this->withProvider($row), array_values($data['entries']));
        $saved = $this->funds->recordMany($fund, $rows, $request->user());

        return ApiResponse::created(['count' => count($saved), 'fund' => $this->full($fund)]);
    }

    /**
     * "Provided by": active staff (HRM > Staff), for the box that lists them
     * with Fund > Providers.
     */
    public function staffOptions(): JsonResponse
    {
        $this->authorize('viewAny', Fund::class);

        // provider_id: they are also a Fund > Providers entry (added from
        // staff), so pickers can list them once, as that provider.
        $providerOf = FundProvider::query()->whereNotNull('staff_id')->pluck('id', 'staff_id');
        $staff = Staff::query()->employees()->active()->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'employee_code'])
            ->map(fn (Staff $s) => ['id' => $s->id, 'name' => $s->fullName(), 'employee_code' => $s->employee_code, 'provider_id' => $providerOf[$s->id] ?? null]);

        return ApiResponse::success($staff);
    }

    /** An active staff member who is not deleted. */
    private function staffRule(): Exists
    {
        return Rule::exists('tenant.staff', 'id')->where('status', Staff::STATUS_ACTIVE)->whereNull('deleted_at');
    }

    /** An active provider. */
    private function providerRule(): Exists
    {
        return Rule::exists('tenant.fund_providers', 'id')->where('is_active', true);
    }

    /**
     * A picked provider's or staff member's name goes into `party` (the "from" on statements).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withProvider(array $data): array
    {
        // A staff member who is also a provider (added from staff) counts
        // as that provider, whichever of the two was picked — so their
        // money in and their monthly duty line up on Providers by month.
        $linked = empty($data['fund_provider_id']) && ! empty($data['staff_id'])
            ? FundProvider::query()->where('staff_id', $data['staff_id'])->value('id')
            : null;
        if ($linked !== null) {
            $data['fund_provider_id'] = $linked;
        }

        if (! empty($data['fund_provider_id'])) {
            $provider = FundProvider::query()->find($data['fund_provider_id']);
            $data['party'] = $provider?->name;
            // Kept on the row too, so the staff member's own history still finds it.
            $data['staff_id'] = $provider?->staff_id;
        } elseif (! empty($data['staff_id'])) {
            $data['party'] = Staff::query()->find($data['staff_id'])?->fullName();
        }

        return $data;
    }

    /** Edit a money in / out row; its ledger entry is reversed and posted again. */
    public function updateEntry(Request $request, FundTransaction $entry): JsonResponse
    {
        $fund = Fund::query()->findOrFail($entry->fund_id);
        $this->authorize('update', $fund);

        $isOut = $entry->type === FundTransaction::OUT;
        $data = $request->validate([
            'amount' => ['required', 'numeric', $isOut ? 'gt:0' : 'min:0', 'max:9999999999'],
            'transacted_on' => ['required', 'date'],
            'for_month' => ['nullable', 'date_format:Y-m'],
            'cash_account_id' => ['required', 'integer', $this->cashAccountRule()],
            'party' => ['nullable', 'string', 'max:255'],
            'fund_provider_id' => $isOut ? ['prohibited'] : ['nullable', 'integer', $this->providerRule()],
            'staff_id' => $isOut ? ['prohibited'] : ['nullable', 'integer', 'prohibits:fund_provider_id', $this->staffRule()],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        $this->funds->update($entry, $this->withProvider($data), $request->user());

        return ApiResponse::success($this->full($fund));
    }

    public function removeEntry(Request $request, FundTransaction $entry): JsonResponse
    {
        $fund = Fund::query()->findOrFail($entry->fund_id);
        $this->authorize('delete', $fund);

        $this->funds->remove($entry, $request->user());

        return ApiResponse::success($this->full($fund));
    }

    /** @return array<string, list<mixed>> */
    private function fundRules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            // A FUND_TYPE Base Data code; an inactive one still counts, so an older fund keeps saving.
            'fund_type' => [$required, 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail): void {
                $known = LookupValue::query()
                    ->where('code', $value)
                    ->whereHas('category', fn ($q) => $q->where('code', Fund::TYPE_CATEGORY))
                    ->exists();
                if (! $known) {
                    $fail(__('Choose a fund type from the list.'));
                }
            }],
            'opened_on' => [$required, 'date'],
            'target_amount' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function full(Fund $fund): FundResource
    {
        $fresh = $this->withTotals(Fund::query())->findOrFail($fund->id);
        $resource = new FundResource($fresh);
        $resource->statement = $this->funds->statement($fresh);

        return $resource;
    }

    /**
     * @param  Builder<Fund>  $query
     * @return Builder<Fund>
     */
    private function withTotals(Builder $query): Builder
    {
        return $query
            ->withSum(['entries as total_in' => fn ($q) => $q->where('type', FundTransaction::IN)], 'amount')
            ->withSum(['entries as total_out' => fn ($q) => $q->where('type', FundTransaction::OUT)], 'amount')
            ->withCount('entries')
            ->withMax('entries as last_entry_on', 'transacted_on');
    }

    private function cashAccountRule(): Exists
    {
        return Rule::exists('tenant.accounts', 'id')->where('is_bank_or_cash', true)->where('is_active', true);
    }
}
