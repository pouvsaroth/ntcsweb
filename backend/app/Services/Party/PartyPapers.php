<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\CommuneMember;
use App\Models\PartyAgent;
use App\Models\PartyPaper;
use App\Models\PartyPaperFile;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The papers received from a candidate or agent (an HRM staff member) for an
 * election year: ticks, and private files under them. Uploading a file ticks
 * its paper; a paper with files can't be unticked. Someone who is both a
 * candidate and an agent that year has one set, kept while they are on
 * either list.
 */
final class PartyPapers
{
    /** What the list's papers filter takes: any missing, all given, or one kind missing. */
    public const FILTERS = ['missing', 'complete', 'no_id_card', 'no_office', 'no_membership_form'];

    public function __construct(private readonly TenantContext $context) {}

    /** @return list<array{type: string, received: bool, files: list<array<string, mixed>>}> every kind of paper, in order */
    public function all(int $year, int $staffId): array
    {
        $papers = $this->papers($year, $staffId)->with('files')->get()->keyBy('type');

        return array_map(fn (string $type) => [
            'type' => $type,
            'received' => $papers->has($type),
            'files' => ($papers->get($type)?->files ?? collect())->map(fn (PartyPaperFile $f) => [
                'id' => $f->id,
                'file_name' => $f->file_name,
                'mime' => $f->mime,
                'size' => $f->size,
                'uploaded_at' => $f->created_at?->toDateString(),
            ])->values()->all(),
        ], PartyPaper::TYPES);
    }

    public function tick(int $year, int $staffId, string $type, bool $received): void
    {
        if ($received) {
            PartyPaper::query()->firstOrCreate(['election_year' => $year, 'staff_id' => $staffId, 'type' => $type]);

            return;
        }

        DB::connection('tenant')->transaction(function () use ($year, $staffId, $type) {
            // Locked, so a file being added right now is not lost with the tick.
            $paper = $this->papers($year, $staffId)->where('type', $type)->lockForUpdate()->first();
            if ($paper?->files()->exists()) {
                throw ValidationException::withMessages(['received' => __('party.papers.hasFiles')]);
            }
            $paper?->delete();
        });
    }

    /** @param  list<UploadedFile>  $files */
    public function addFiles(int $year, int $staffId, string $type, array $files, ?int $userId): void
    {
        $disk = Storage::disk('local');
        $folder = $this->context->getOrFail()->storagePath('party-papers', (string) $staffId);
        $stored = [];

        try {
            DB::connection('tenant')->transaction(function () use ($year, $staffId, $type, $files, $userId, $folder, &$stored) {
                $id = PartyPaper::query()->firstOrCreate(['election_year' => $year, 'staff_id' => $staffId, 'type' => $type])->id;
                $paper = PartyPaper::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                foreach ($files as $file) {
                    $path = $file->storeAs($folder, Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'bin'), 'local');
                    abort_if($path === false, 500, 'Failed to store an uploaded file.');
                    $stored[] = $path;
                    $paper->files()->create([
                        'file_path' => $path,
                        'file_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                        'mime' => $file->getMimeType(),
                        'size' => (int) $file->getSize(),
                        'uploaded_by' => $userId,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            $disk->delete($stored);

            throw $e;
        }
    }

    /** One of this person's files for the year, or 404. */
    public function file(int $year, int $staffId, int $fileId): PartyPaperFile
    {
        return PartyPaperFile::query()
            ->whereHas('paper', fn (Builder $q) => $q->where('election_year', $year)->where('staff_id', $staffId))
            ->findOrFail($fileId);
    }

    private function hasFiles(int $year, int $staffId): bool
    {
        return $this->papers($year, $staffId)->whereHas('files')->exists();
    }

    /** The paper stays ticked: the paper itself was still received. */
    public function removeFile(PartyPaperFile $file): void
    {
        $file->delete();
        Storage::disk('local')->delete($file->file_path);
    }

    /**
     * A list row was saved with another year or person. Their papers stay if
     * the other list still has them that year; else they go to the new year,
     * or, when another person was picked, the ticks are removed (but never
     * files: that is refused). Call after saving the row, inside a school
     * transaction.
     */
    public function follow(int $oldYear, int $oldStaffId, int $year, int $staffId): void
    {
        if ([$oldYear, $oldStaffId] === [$year, $staffId] || $this->listed($oldYear, $oldStaffId)) {
            return;
        }
        if ($oldStaffId === $staffId) {
            $this->moveYear($staffId, $oldYear, $year);

            return;
        }
        if ($this->hasFiles($oldYear, $oldStaffId)) {
            throw ValidationException::withMessages(['staff_id' => __('party.papers.removeFirst')]);
        }
        $this->removeAll($oldYear, $oldStaffId);
    }

    /**
     * A list row was deleted: its papers and files go, unless the person is
     * still on the other list that year. Call after deleting the row, inside
     * a school transaction.
     */
    public function release(int $year, int $staffId): void
    {
        if (! $this->listed($year, $staffId)) {
            $this->removeAll($year, $staffId);
        }
    }

    /** On the year's Candidates or Agents list? */
    private function listed(int $year, int $staffId): bool
    {
        return CommuneMember::query()->where('election_year', $year)->where('staff_id', $staffId)->exists()
            || PartyAgent::query()->where('election_year', $year)->where('staff_id', $staffId)->exists();
    }

    /** Everything kept for this person and year, files included. */
    private function removeAll(int $year, int $staffId): void
    {
        $paths = [];
        foreach ($this->papers($year, $staffId)->with('files')->get() as $paper) {
            foreach ($paper->files as $file) {
                $paths[] = $file->file_path;
                $file->delete();
            }
            $paper->delete();
        }
        // Only once the rows are really gone: a rolled-back delete keeps its files.
        if ($paths !== []) {
            DB::connection('tenant')->afterCommit(fn () => Storage::disk('local')->delete($paths));
        }
    }

    /** Their papers go to another year, joining any already there. */
    private function moveYear(int $staffId, int $from, int $to): void
    {
        $there = $this->papers($to, $staffId)->get()->keyBy('type');
        foreach ($this->papers($from, $staffId)->get() as $paper) {
            $existing = $there->get($paper->type);
            if ($existing === null) {
                $paper->update(['election_year' => $to]);

                continue;
            }
            foreach ($paper->files as $file) {
                $file->update(['party_paper_id' => $existing->id]);
            }
            $paper->delete();
        }
    }

    /**
     * The kinds received, for a list of rows.
     *
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $rows  each with election_year and staff_id
     * @return \Closure(int, int): list<string> (year, staff id) => kinds, in order
     */
    public function received(Collection $rows): \Closure
    {
        $papers = $rows->isEmpty() ? collect() : PartyPaper::query()
            ->whereIn('election_year', $rows->pluck('election_year')->unique()->values())
            ->whereIn('staff_id', $rows->pluck('staff_id')->unique()->values())
            ->get(['election_year', 'staff_id', 'type'])
            ->groupBy(fn (PartyPaper $p) => "{$p->election_year}:{$p->staff_id}");

        return fn (int $year, int $staffId) => array_values(array_intersect(
            PartyPaper::TYPES,
            $papers->get("{$year}:{$staffId}", collect())->pluck('type')->all(),
        ));
    }

    /**
     * Keep the list's rows that match one of FILTERS. `$query`'s table has
     * election_year and staff_id columns.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public function filter(Builder $query, string $filter): void
    {
        $table = $query->getModel()->getTable();
        $has = fn (string $type) => PartyPaper::query()->selectRaw('1')
            ->whereColumn('party_papers.election_year', "{$table}.election_year")
            ->whereColumn('party_papers.staff_id', "{$table}.staff_id")
            ->where('party_papers.type', $type)
            ->toBase();

        match ($filter) {
            'missing' => $query->where(function (Builder $any) use ($has) {
                foreach (PartyPaper::REQUIRED as $type) {
                    $any->orWhereNotExists($has($type));
                }
            }),
            'complete' => array_map(fn (string $type) => $query->whereExists($has($type)), PartyPaper::REQUIRED),
            default => $query->whereNotExists($has(substr($filter, 3))),
        };
    }

    /** @return Builder<PartyPaper> */
    private function papers(int $year, int $staffId): Builder
    {
        return PartyPaper::query()->where('election_year', $year)->where('staff_id', $staffId);
    }
}
