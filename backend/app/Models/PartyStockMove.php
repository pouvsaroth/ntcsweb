<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tenant-owned. Political Party > Gift stock: gifts received (`in`, from
 * someone) or given out (`out`, to someone) on a date, one line per item.
 * The person is a party person (`staff_id`) or anyone else by name.
 *
 * @property string $type
 * @property Carbon $moved_on
 * @property int|null $staff_id
 */
#[Fillable(['type', 'moved_on', 'staff_id', 'person_name', 'person_phone', 'person_place', 'purpose', 'note', 'created_by'])]
class PartyStockMove extends Model
{
    public const IN = 'in';

    public const OUT = 'out';

    public const TYPES = [self::IN, self::OUT];

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['moved_on' => 'date'];
    }

    /** @return HasMany<PartyStockMoveLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PartyStockMoveLine::class);
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /** Who gave or got it: the party person's name, or the name typed in. */
    public function personName(): string
    {
        return $this->staff?->fullName() ?: ($this->person_name ?? '');
    }
}
