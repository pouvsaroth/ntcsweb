<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tenant-owned. Fund > Providers: a duty provider gives `amount` (in the
 * fund's currency) to one fund every month from `from_month` until
 * `to_month` (null = no end). Months are stored as their 1st day. Periods
 * of one provider for the same fund never overlap (FundProviderDutyController).
 * Providers by month compares them with the money in (FundProvidersByMonthReport).
 *
 * @property int $fund_provider_id
 * @property int $fund_id
 * @property string $amount
 * @property Carbon $from_month
 * @property Carbon|null $to_month
 */
#[Fillable(['fund_provider_id', 'fund_id', 'amount', 'from_month', 'to_month', 'note', 'created_by'])]
class FundProviderDuty extends Model
{
    use Auditable;

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'from_month' => 'date', 'to_month' => 'date'];
    }

    /** @return BelongsTo<FundProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(FundProvider::class, 'fund_provider_id');
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** Due in this month ('YYYY-MM'). */
    public function covers(string $month): bool
    {
        return $this->from_month->format('Y-m') <= $month
            && ($this->to_month === null || $this->to_month->format('Y-m') >= $month);
    }

    public function auditModule(): string
    {
        return 'Fund';
    }

    public function auditDisplayName(): string
    {
        return 'Duty provider';
    }
}
