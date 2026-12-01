<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\PartyAgent;

/** Political Party > Candidates & Agents, Agents: their papers. */
final class PartyAgentPaperController extends PartyPaperController
{
    protected function row(int $id): PartyAgent
    {
        return PartyAgent::query()->findOrFail($id);
    }
}
