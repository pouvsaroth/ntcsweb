<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CommuneMember;
use App\Models\PartyAgent;
use App\Services\Party\PartyPapers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Political Party > Candidates & Agents: a candidate's or agent's papers (ID card,
 * office, membership form, other) for their election year. Files are
 * private: only sent through download(). Reading follows
 * commune-members.view, changing commune-members.update. Every change
 * answers with all the papers as they are now.
 */
abstract class PartyPaperController extends Controller
{
    public function __construct(private readonly PartyPapers $papers) {}

    /** The list row whose papers these are, or 404. */
    abstract protected function row(int $id): CommuneMember|PartyAgent;

    public function index(int $id): JsonResponse
    {
        $row = $this->row($id);
        $this->authorize('viewAny', $row::class);

        return $this->all($row);
    }

    public function update(Request $request, int $id, string $type): JsonResponse
    {
        $row = $this->row($id);
        $this->authorize('update', $row);
        $data = $request->validate(['received' => ['required', 'boolean']]);
        $this->papers->tick($row->election_year, $row->staff_id, $type, (bool) $data['received']);

        return $this->all($row);
    }

    public function storeFiles(Request $request, int $id, string $type): JsonResponse
    {
        $row = $this->row($id);
        $this->authorize('update', $row);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp'],
        ], [], ['files.*' => 'file']);
        $this->papers->addFiles(
            $row->election_year,
            $row->staff_id,
            $type,
            array_values($request->file('files')),
            $request->user()?->getKey(),
        );

        return $this->all($row);
    }

    public function download(int $id, int $file): StreamedResponse
    {
        $row = $this->row($id);
        $this->authorize('viewAny', $row::class);
        $found = $this->papers->file($row->election_year, $row->staff_id, $file);
        abort_unless(Storage::disk('local')->exists($found->file_path), 404);

        return Storage::disk('local')->response($found->file_path, $found->file_name, [
            'Content-Type' => $found->mime ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'attachment');
    }

    public function destroyFile(int $id, int $file): JsonResponse
    {
        $row = $this->row($id);
        $this->authorize('update', $row);
        $this->papers->removeFile($this->papers->file($row->election_year, $row->staff_id, $file));

        return $this->all($row);
    }

    private function all(CommuneMember|PartyAgent $row): JsonResponse
    {
        return ApiResponse::success($this->papers->all($row->election_year, $row->staff_id));
    }
}
