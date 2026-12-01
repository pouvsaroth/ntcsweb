<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tenant-owned. Political Party > Candidates & Agents: a paper received from
 * a person for an election year (the row existing = ticked), with its
 * private files. See PartyPapers.
 */
#[Fillable(['election_year', 'staff_id', 'type'])]
class PartyPaper extends Model
{
    use Auditable;

    /** The papers everyone has to give; "missing" and "complete" count these. */
    public const REQUIRED = ['id_card', 'office', 'membership_form'];

    public const TYPES = [...self::REQUIRED, 'other'];

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['election_year' => 'integer', 'staff_id' => 'integer'];
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }

    /** @return HasMany<PartyPaperFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(PartyPaperFile::class)->orderBy('id');
    }

    public function auditModule(): string
    {
        return 'Political Party';
    }
}
