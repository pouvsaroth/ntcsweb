<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PreCertificate;
use App\Support\Academic\ExamMention;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as Status;

/**
 * Examination > Pre Certificate: students given a certificate with its
 * details typed by hand (book, course, exam date, mention, score), then
 * printed on a certificate design and marked Issued like the Certificate
 * tab. Printing itself happens in the browser (ExamPreCertificate.vue).
 */
final class PreCertificateController extends Controller
{
    private const WITH = ['student', 'book', 'academicYear'];

    /** GET /pre-certificates — filters: search (student), academic_year_id, issued=no. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PreCertificate::class);

        $query = PreCertificate::query()->with(self::WITH)
            ->when($request->filled('academic_year_id'), fn (Builder $q) => $q->where('academic_year_id', (int) $request->input('academic_year_id')))
            ->when($request->input('issued') === 'no', fn (Builder $q) => $q->whereNull('issued_date'))
            ->when(trim((string) $request->input('search')) !== '', function (Builder $q) use ($request) {
                $term = '%'.trim((string) $request->input('search')).'%';
                $q->where(fn (Builder $w) => $w
                    ->where('file_code', 'ilike', $term)
                    ->orWhere('course', 'ilike', $term)
                    ->orWhereHas('student', fn (Builder $s) => $s->where(fn (Builder $n) => $n
                        ->where('first_name', 'ilike', $term)
                        ->orWhere('last_name', 'ilike', $term)
                        ->orWhere('english_name', 'ilike', $term)
                        ->orWhere('student_code', 'ilike', $term))));
            })
            ->orderByDesc('exam_date')->orderByDesc('id');

        $page = $query->paginate(min(100, max(1, (int) $request->input('per_page', 25))));
        $page->setCollection($page->getCollection()->map(fn (PreCertificate $c) => $this->present($c)));

        return ApiResponse::success($page);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PreCertificate::class);
        $data = $this->validated($request);
        $data['created_by'] = $request->user()?->getKey();

        $certificate = PreCertificate::query()->create($data);

        return ApiResponse::success($this->present($certificate->load(self::WITH)), status: Status::HTTP_CREATED);
    }

    public function update(Request $request, PreCertificate $preCertificate): JsonResponse
    {
        $this->authorize('update', PreCertificate::class);
        $preCertificate->update($this->validated($request));

        return ApiResponse::success($this->present($preCertificate->refresh()->load(self::WITH)));
    }

    public function destroy(PreCertificate $preCertificate): JsonResponse
    {
        $this->authorize('delete', PreCertificate::class);
        $preCertificate->delete();

        return ApiResponse::noContent();
    }

    /**
     * POST /pre-certificates/issued — marks the ticked certificates Issued on
     * a date, or with `temporary` records it as their Temporary issue date.
     */
    public function issued(Request $request): JsonResponse
    {
        $this->authorize('update', PreCertificate::class);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
            'issued_date' => ['required', 'date', 'before_or_equal:today'],
            'remark' => ['nullable', 'string', 'max:500'],
            'temporary' => ['sometimes', 'boolean'],
        ]);

        $certificates = PreCertificate::query()->whereIn('id', $data['ids'])->get();
        $values = ($data['temporary'] ?? false)
            ? ['temporary_issued_date' => $data['issued_date']]
            : ['issued_date' => $data['issued_date'], 'issued_remark' => $data['remark'] ?? null, 'issued_by' => $request->user()?->getKey()];
        $certificates->each->update($values);

        return ApiResponse::success($certificates->map(fn (PreCertificate $c) => $this->present($c->refresh()->load(self::WITH)))->values());
    }

    /**
     * The whole form: a field left out is cleared, as the form always sends every field.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $empty = array_fill_keys(['book_id', 'course', 'score', 'academic_year_id', 'file_code', 'note'], null);

        return $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('tenant.students', 'id')->whereNull('deleted_at')],
            'book_id' => ['nullable', 'integer', Rule::exists('tenant.books', 'id')->whereNull('deleted_at')],
            'course' => ['nullable', 'string', 'max:150'],
            'exam_date' => ['required', 'date'],
            'mention' => ['required', Rule::in([ExamMention::EXCELLENT, ExamMention::VERY_GOOD, ExamMention::GOOD])],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'academic_year_id' => ['nullable', 'integer', Rule::exists('tenant.academic_years', 'id')->whereNull('deleted_at')],
            'file_code' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]) + $empty;
    }

    /** @return array<string, mixed> */
    private function present(PreCertificate $c): array
    {
        $student = $c->student;

        return [
            'id' => $c->id,
            'student' => $student === null ? null : [
                'id' => $student->id,
                'student_code' => $student->student_code,
                'name' => $student->fullName(),
                'english_name' => $student->english_name,
                'gender' => $student->gender,
                'date_of_birth' => $student->date_of_birth?->toDateString(),
                'photo_url' => $student->photoUrl(),
            ],
            'book' => $c->book === null ? null : ['id' => $c->book->id, 'title' => $c->book->title],
            'course' => $c->course,
            'exam_date' => $c->exam_date->toDateString(),
            'mention' => $c->mention,
            'score' => $c->score === null ? null : rtrim(rtrim((string) $c->score, '0'), '.'),
            'academic_year' => $c->academicYear === null ? null : ['id' => $c->academicYear->id, 'name' => $c->academicYear->name],
            'file_code' => $c->file_code,
            'note' => $c->note,
            'temporary_issued_date' => $c->temporary_issued_date?->toDateString(),
            'issued_date' => $c->issued_date?->toDateString(),
            'issued_remark' => $c->issued_remark,
        ];
    }
}
