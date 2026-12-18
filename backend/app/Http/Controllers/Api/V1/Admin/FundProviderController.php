<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\FundProviderResource;
use App\Http\Responses\ApiResponse;
use App\Models\FundProvider;
use App\Models\FundTransaction;
use App\Models\Staff;
use App\Support\Query\ApiQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fund > Providers: the people who give money to the funds, with what each
 * has given. A provider can be added from HRM > Staff (`staff_id`): their
 * name, gender and phone then follow the staff record. A duty provider gives
 * a set amount every month — see FundProviderDutyController.
 */
final class FundProviderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', FundProvider::class);

        $given = fn (string $currency) => FundTransaction::query()
            ->selectRaw('COALESCE(SUM(fund_transactions.amount), 0)')
            ->join('funds', 'funds.id', '=', 'fund_transactions.fund_id')
            ->whereColumn('fund_transactions.fund_provider_id', 'fund_providers.id')
            ->where('fund_transactions.type', FundTransaction::IN)
            ->where('funds.currency', $currency);

        $thisMonth = now()->startOfMonth()->toDateString();
        $query = FundProvider::query()->select('fund_providers.*')->selectSub($given('USD'), 'given_usd')->selectSub($given('KHR'), 'given_khr')
            ->with(['staff:id,employee_code', 'duties' => fn ($q) => $q->with('fund:id,name,currency')]);

        // filter[duty]=true: only providers with a duty this month.
        $duty = $request->input('filter.duty');
        if ($duty === 'true' || $duty === '1') {
            $query->whereHas('duties', fn (Builder $q) => $q->whereDate('from_month', '<=', $thisMonth)
                ->where(fn (Builder $q) => $q->whereNull('to_month')->orWhereDate('to_month', '>=', $thisMonth)));
        }

        $providers = ApiQuery::for($query, $request)
            ->searchable('name', 'code', 'phone')
            ->filterable(['is_active'])
            ->sortable(['name', 'code', 'created_at'], default: 'name')
            ->paginate();

        return ApiResponse::success(FundProviderResource::collection($providers));
    }

    /**
     * A new provider, or one added from staff (`staff_id`): then name,
     * gender and phone are taken from the staff record, and money in they
     * already gave as staff moves under the provider.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', FundProvider::class);

        $staffId = $request->input('staff_id');
        if ($staffId === null || $staffId === '') {
            $provider = FundProvider::query()->create($request->validate($this->rules(required: true)));

            return ApiResponse::created(new FundProviderResource($provider->refresh()));
        }

        $data = $request->validate([
            'staff_id' => [
                'integer',
                Rule::exists('tenant.staff', 'id')->whereNull('deleted_at'),
                Rule::unique('tenant.fund_providers', 'staff_id'),
            ],
            ...array_intersect_key($this->rules(required: false), array_flip(['address', 'notes', 'is_active'])),
        ], ['staff_id.unique' => __('This staff member is already a provider.')]);

        $staff = Staff::query()->findOrFail($data['staff_id']);
        $provider = DB::connection((new FundProvider)->getConnectionName())->transaction(function () use ($data, $staff) {
            $provider = FundProvider::query()->create([...$data, ...FundProvider::staffDetails($staff)]);
            FundTransaction::query()
                ->where('staff_id', $staff->id)
                ->whereNull('fund_provider_id')
                ->where('type', FundTransaction::IN)
                ->update(['fund_provider_id' => $provider->id, 'party' => $provider->name]);

            return $provider;
        });

        return ApiResponse::created(new FundProviderResource($provider->refresh()->load('staff:id,employee_code')));
    }

    public function show(FundProvider $fundProvider): JsonResponse
    {
        $this->authorize('view', $fundProvider);

        return ApiResponse::success(new FundProviderResource($fundProvider->load(['staff:id,employee_code', 'duties.fund:id,name,currency'])));
    }

    /** A provider added from staff keeps the staff member's name, gender and phone. */
    public function update(Request $request, FundProvider $fundProvider): JsonResponse
    {
        $this->authorize('update', $fundProvider);

        $data = $request->validate($this->rules(required: false));
        if ($fundProvider->staff_id !== null) {
            unset($data['name'], $data['gender'], $data['phone']);
        }
        $fundProvider->update($data);

        return ApiResponse::success(new FundProviderResource($fundProvider->load('staff:id,employee_code')));
    }

    /** A provider who has given money cannot be deleted; mark them inactive instead. */
    public function destroy(FundProvider $fundProvider): JsonResponse
    {
        $this->authorize('delete', $fundProvider);

        if ($fundProvider->entries()->exists()) {
            throw ValidationException::withMessages(['name' => __('This provider has given money to a fund, so they cannot be deleted. Mark them inactive instead.')]);
        }
        $fundProvider->delete();

        return ApiResponse::noContent();
    }

    /** GET /fund-providers/staff-options — Add from staff: working staff who are not a provider yet. */
    public function staffOptions(): JsonResponse
    {
        $this->authorize('create', FundProvider::class);

        $staff = Staff::query()->employees()->active()
            ->whereNotIn('id', FundProvider::query()->whereNotNull('staff_id')->select('staff_id'))
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'employee_code', 'gender', 'phone'])
            ->map(fn (Staff $s) => ['id' => $s->id, 'name' => $s->fullName(), 'employee_code' => $s->employee_code, 'gender' => $s->gender, 'phone' => $s->phone]);

        return ApiResponse::success($staff);
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $required): array
    {
        $sometimes = $required ? [] : ['sometimes'];

        return [
            'name' => [...$sometimes, 'required', 'string', 'max:255'],
            'gender' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
