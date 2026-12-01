<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\CommuneMember;

/** Political Party > Candidates & Agents, Candidates: their papers. */
final class CommuneMemberPaperController extends PartyPaperController
{
    protected function row(int $id): CommuneMember
    {
        return CommuneMember::query()->findOrFail($id);
    }
}
