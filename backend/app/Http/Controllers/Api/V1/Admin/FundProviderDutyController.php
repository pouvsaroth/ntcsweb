<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\FundProviderResource;
use App\Http\Responses\ApiResponse;
use App\Models\Fund;
use App\Models\FundProvider;
use App\Models\FundProviderDuty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fund > Providers > Duty: a duty provider gives `amount` to one fund every
 * month from a month (until a month, or with no end). Periods of one
 * provider for the same fund may not overlap; to change the amount, end the
 * old period and start a new one. Needs funds.update.
 */
final class FundProviderDutyController extends Controller
{
    /** POST /fund-providers/{fundProvider}/duties */
    public function store(Request $request, FundProvider $fundProvider): JsonResponse
    {
        $this->authorize('update', $fundProvider);

        $data = $this->validated($request);
        $this->ensureNoOverlap($fundProvider, $data, null);

        $duty = $fundProvider->duties()->create([...$data, 'created_by' => $request->user()->id]);

        return ApiResponse::created(FundProviderResource::duty($duty->load('fund:id,name,currency')));
    }

    /** PUT /fund-provider-duties/{duty} */
    public function update(Request $request, FundProviderDuty $duty): JsonResponse
    {
        $this->authorize('update', $duty->provider);

        $data = $this->validated($request);
        $this->ensureNoOverlap($duty->provider, $data, $duty->id);
        $duty->update($data);

        return ApiResponse::success(FundProviderResource::duty($duty->fresh()->load('fund:id,name,currency')));
    }

    /** DELETE /fund-provider-duties/{duty} */
    public function destroy(FundProviderDuty $duty): JsonResponse
    {
        $this->authorize('update', $duty->provider);
        $duty->delete();

        return ApiResponse::noContent();
    }

    /** @return array{fund_id:int, amount:float, from_month:string, to_month:?string, note:?string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'fund_id' => ['required', 'integer', Rule::exists('tenant.funds', 'id')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'from_month' => ['required', 'date_format:Y-m'],
            'to_month' => ['nullable', 'date_format:Y-m', 'after_or_equal:from_month'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $fund = Fund::query()->findOrFail($data['fund_id']);
        if ($fund->status !== 'active') {
            throw ValidationException::withMessages(['fund_id' => __('This fund is closed. Pick an open fund.')]);
        }

        return [
            'fund_id' => (int) $data['fund_id'],
            'amount' => round((float) $data['amount'], 2),
            'from_month' => $data['from_month'].'-01',
            'to_month' => filled($data['to_month'] ?? null) ? $data['to_month'].'-01' : null,
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
        ];
    }

    /**
     * One period at a time per fund (an open end runs "until further notice").
     *
     * @param  array{fund_id:int, from_month:string, to_month:?string}  $data
     */
    private function ensureNoOverlap(FundProvider $provider, array $data, ?int $ignoreId): void
    {
        $clash = $provider->duties()
            ->where('fund_id', $data['fund_id'])
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(fn ($q) => $q->whereNull('to_month')->orWhereDate('to_month', '>=', $data['from_month']))
            ->when($data['to_month'] !== null, fn ($q) => $q->whereDate('from_month', '<=', $data['to_month']))
            ->first();

        if ($clash !== null) {
            $month = fn (?Carbon $m) => $m?->format('m-Y') ?? __('no end');
            throw ValidationException::withMessages(['from_month' => __('This overlaps their duty for this fund from :from to :to. End that one first or pick other months.', [
                'from' => $month($clash->from_month),
                'to' => $month($clash->to_month),
            ])]);
        }
    }
}
