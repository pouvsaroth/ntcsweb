<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\CommuneMember;
use App\Services\Party\PartyPapers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Political Party > Candidates & Agents: a candidate's papers (ID card,
 * office, membership form, other) for their election year. Files are
 * private: only sent through download(). Reading follows
 * commune-members.view, changing commune-members.update. Every change
 * answers with all the papers as they are now.
 */
final class CommuneMemberPaperController extends Controller
{
    public function __construct(private readonly PartyPapers $papers) {}

    public function index(CommuneMember $communeMember): JsonResponse
    {
        $this->authorize('viewAny', CommuneMember::class);

        return $this->all($communeMember);
    }

    public function update(Request $request, CommuneMember $communeMember, string $type): JsonResponse
    {
        $this->authorize('update', $communeMember);
        $data = $request->validate(['received' => ['required', 'boolean']]);
        $this->papers->tick($communeMember->election_year, $communeMember->staff_id, $type, (bool) $data['received']);

        return $this->all($communeMember);
    }

    public function storeFiles(Request $request, CommuneMember $communeMember, string $type): JsonResponse
    {
        $this->authorize('update', $communeMember);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp', 'extensions:pdf,jpg,jpeg,png,webp'],
        ], [], ['files.*' => 'file']);
        $this->papers->addFiles(
            $communeMember->election_year,
            $communeMember->staff_id,
            $type,
            array_values($request->file('files')),
            $request->user()?->getKey(),
        );

        return $this->all($communeMember);
    }

    public function download(CommuneMember $communeMember, int $file): StreamedResponse
    {
        $this->authorize('viewAny', CommuneMember::class);
        $row = $this->papers->file($communeMember->election_year, $communeMember->staff_id, $file);
        abort_unless(Storage::disk('local')->exists($row->file_path), 404);

        return Storage::disk('local')->response($row->file_path, $row->file_name, [
            'Content-Type' => $row->mime ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'attachment');
    }

    public function destroyFile(CommuneMember $communeMember, int $file): JsonResponse
    {
        $this->authorize('update', $communeMember);
        $this->papers->removeFile($this->papers->file($communeMember->election_year, $communeMember->staff_id, $file));

        return $this->all($communeMember);
    }

    private function all(CommuneMember $member): JsonResponse
    {
        return ApiResponse::success($this->papers->all($member->election_year, $member->staff_id));
    }
}
