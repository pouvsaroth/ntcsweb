<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant-owned, one row (see current()). The heading, reference codes and
 * signer of the Candidates & Agents documents (see PartyDocuments). The
 * logo is the organisation's own.
 */
#[Fillable(self::FIELDS)]
class PartyReportSetting extends Model
{
    use Auditable;

    public const FIELDS = ['party_name', 'motto', 'candidate_ref', 'agent_ref', 'approver_name'];

    protected $connection = 'tenant';

    /** The saved settings, or empty ones not saved yet. */
    public static function current(): self
    {
        return self::query()->orderBy('id')->first() ?? new self;
    }

    public function auditModule(): string
    {
        return 'Political Party';
    }
}
