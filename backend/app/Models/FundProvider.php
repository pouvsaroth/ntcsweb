<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\FundProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant-owned. Fund > Providers: someone who gives money to a fund.
 * `code` (P00001) is given from the id on create.
 *
 * Added from staff (`staff_id`): name, gender and phone are copied from the
 * staff record and kept in step with it (syncFromStaff(), called by Staff).
 * A duty provider gives a set amount to a fund every month (duties()).
 */
#[Fillable(['staff_id', 'name', 'gender', 'phone', 'address', 'notes', 'is_active'])]
class FundProvider extends Model
{
    /** @use HasFactory<FundProviderFactory> */
    use Auditable, HasFactory;

    protected $connection = 'tenant';

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (FundProvider $provider) {
            if ($provider->code === null) {
                $provider->forceFill(['code' => sprintf('P%05d', $provider->id)])->saveQuietly();
            }
        });
    }

    /** @return HasMany<FundTransaction, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(FundTransaction::class);
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }

    /** @return HasMany<FundProviderDuty, $this> */
    public function duties(): HasMany
    {
        return $this->hasMany(FundProviderDuty::class)->orderBy('from_month');
    }

    /** The staff member's name, gender and phone (for a provider added from staff). */
    public static function staffDetails(Staff $staff): array
    {
        return ['name' => $staff->fullName(), 'gender' => $staff->gender, 'phone' => $staff->phone];
    }

    /** Staff saved: their provider (if any) takes the new name, gender and phone. */
    public static function syncFromStaff(Staff $staff): void
    {
        static::query()->where('staff_id', $staff->id)->get()
            ->each(fn (self $provider) => $provider->update(self::staffDetails($staff)));
    }

    public function auditModule(): string
    {
        return 'Fund';
    }
}
