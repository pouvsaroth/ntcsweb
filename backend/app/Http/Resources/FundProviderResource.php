<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FundProvider;
use App\Models\FundProviderDuty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FundProvider
 */
class FundProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'gender' => $this->gender,
            'phone' => $this->phone,
            'address' => $this->address,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            // Added from HRM > Staff: name, gender and phone follow the staff record.
            'staff_id' => $this->staff_id,
            'employee_code' => $this->whenLoaded('staff', fn () => $this->staff?->employee_code),
            // Money given so far, per currency (on the list).
            'given' => $this->when(isset($this->given_usd) || isset($this->given_khr), fn () => [
                'USD' => round((float) ($this->given_usd ?? 0), 2),
                'KHR' => round((float) ($this->given_khr ?? 0), 2),
            ]),
            // Duty provider: what they give every month, and the periods.
            'duties' => $this->whenLoaded('duties', fn () => $this->duties->map(fn (FundProviderDuty $d) => self::duty($d))->values()),
            'current_duties' => $this->whenLoaded('duties', function () {
                $month = now()->format('Y-m');

                return $this->duties->filter(fn (FundProviderDuty $d) => $d->covers($month))->map(fn (FundProviderDuty $d) => self::duty($d))->values();
            }),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function duty(FundProviderDuty $d): array
    {
        return [
            'id' => $d->id,
            'fund' => $d->fund !== null ? ['id' => $d->fund->id, 'name' => $d->fund->name, 'currency' => $d->fund->currency] : null,
            'amount' => (float) $d->amount,
            'from_month' => $d->from_month->format('Y-m'),
            'to_month' => $d->to_month?->format('Y-m'),
            'note' => $d->note,
        ];
    }
}
