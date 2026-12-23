<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\PartyStockItem;
use App\Models\PartyStockMove;
use App\Models\PartyStockMoveLine;
use App\Models\Staff;
use App\Services\Party\PartyStockPdf;
use App\Services\Party\PartyStockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as Status;

/**
 * Political Party > Gift stock: the items kept with what is in stock, gifts
 * received and given out (PartyStockService), each item's stock card, and
 * PDFs of the stock and of the movements.
 */
final class PartyStockController extends Controller
{
    public function __construct(private readonly PartyStockService $stock) {}

    // --- Items ---------------------------------------------------------------

    public function items(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PartyStockItem::class);

        return ApiResponse::success($this->itemRows($request));
    }

    /**
     * A new item, and optionally what was received of it: `received_quantity`
     * on `received_on` from a party person (`received_staff_id`) or anyone
     * else (`received_from`) — recorded as a receipt, as on Receive gift.
     */
    public function storeItem(Request $request): JsonResponse
    {
        $this->authorize('manage', PartyStockItem::class);
        $itemData = $this->itemData($request);
        $received = $request->validate([
            'received_quantity' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'received_on' => ['nullable', 'required_with:received_quantity', 'date'],
            'received_staff_id' => ['nullable', 'integer', Rule::exists('tenant.staff', 'id')->whereNull('deleted_at')],
            'received_from' => ['nullable', 'string', 'max:150'],
            'received_phone' => ['nullable', 'string', 'max:40'],
        ]);
        $quantity = $received['received_quantity'] ?? null;
        if ($quantity !== null) {
            $this->authorize('receive', PartyStockItem::class);
            if (empty($received['received_staff_id']) && trim((string) ($received['received_from'] ?? '')) === '') {
                throw ValidationException::withMessages(['received_from' => __('Say who gave it.')]);
            }
        }

        $item = DB::connection('tenant')->transaction(function () use ($request, $itemData, $received, $quantity) {
            $item = PartyStockItem::query()->create([...$itemData, 'created_by' => $request->user()?->getKey()]);
            if ($quantity !== null) {
                $party = ! empty($received['received_staff_id']);
                $this->stock->record([
                    'type' => PartyStockMove::IN,
                    'moved_on' => $received['received_on'],
                    'staff_id' => $party ? (int) $received['received_staff_id'] : null,
                    'person_name' => $party ? null : trim((string) $received['received_from']),
                    'person_phone' => $party ? null : ($received['received_phone'] ?? null),
                    'note' => $itemData['note'] ?? null,
                ], [['party_stock_item_id' => $item->id, 'quantity' => $quantity]], $request->user()?->getKey());
            }

            return $item;
        });

        return ApiResponse::success($this->presentItem($item, $this->stock->balances([$item->id])[$item->id] ?? []), status: Status::HTTP_CREATED);
    }

    public function updateItem(Request $request, PartyStockItem $item): JsonResponse
    {
        $this->authorize('manage', PartyStockItem::class);
        $item->update($this->itemData($request, $item));

        return ApiResponse::success($this->presentItem($item, $this->stock->balances([$item->id])[$item->id] ?? []));
    }

    /** Only an item that never moved; otherwise set it inactive. */
    public function destroyItem(PartyStockItem $item): JsonResponse
    {
        $this->authorize('manage', PartyStockItem::class);
        if ($item->lines()->exists()) {
            throw ValidationException::withMessages(['item' => __('This item has stock movements: set it inactive instead.')]);
        }
        $item->delete();

        return ApiResponse::noContent();
    }

    /** Every receipt and issue of one item, oldest first, with the stock after each. */
    public function card(PartyStockItem $item): JsonResponse
    {
        $this->authorize('viewAny', PartyStockItem::class);
        $left = 0.0;
        $rows = PartyStockMoveLine::query()
            ->with('move.staff')
            ->join('party_stock_moves', 'party_stock_moves.id', '=', 'party_stock_move_lines.party_stock_move_id')
            ->where('party_stock_item_id', $item->id)
            ->orderBy('party_stock_moves.moved_on')->orderBy('party_stock_moves.id')
            ->get(['party_stock_move_lines.*'])
            ->map(function (PartyStockMoveLine $line) use (&$left) {
                $q = (float) $line->quantity;
                $in = $line->move->type === PartyStockMove::IN;
                $left = round($left + ($in ? $q : -$q), 2);

                return [
                    'move_id' => $line->party_stock_move_id,
                    'moved_on' => $line->move->moved_on->toDateString(),
                    'type' => $line->move->type,
                    'person' => $line->move->personName(),
                    'purpose' => $line->move->purpose,
                    'in' => $in ? $q : null,
                    'out' => $in ? null : $q,
                    'balance' => $left,
                    'note' => $line->note,
                ];
            });

        return ApiResponse::success(['item' => $this->presentItem($item, $this->stock->balances([$item->id])[$item->id] ?? []), 'rows' => $rows]);
    }

    public function itemsPdf(Request $request, PartyStockPdf $pdf): Response
    {
        $this->authorize('viewAny', PartyStockItem::class);

        return $this->pdfResponse($pdf->stockPdf($this->itemRows($request)), 'party-stock');
    }

    // --- Movements -----------------------------------------------------------

    public function moves(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PartyStockItem::class);
        $page = $this->filteredMoves($request)->paginate(min(100, max(1, (int) $request->input('per_page', 25))));
        $page->setCollection($page->getCollection()->map(fn (PartyStockMove $m) => $this->presentMove($m)));

        return ApiResponse::success($page);
    }

    /** A receipt (party-stock.receive) or an issue (party-stock.issue). */
    public function storeMove(Request $request): JsonResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(PartyStockMove::TYPES)]])['type'];
        $this->authorize($type === PartyStockMove::IN ? 'receive' : 'issue', PartyStockItem::class);

        $data = $request->validate([
            'moved_on' => ['required', 'date'],
            'staff_id' => ['nullable', 'integer', Rule::exists('tenant.staff', 'id')->whereNull('deleted_at')],
            'person_name' => ['nullable', 'required_without:staff_id', 'string', 'max:150'],
            'person_phone' => ['nullable', 'string', 'max:40'],
            'person_place' => ['nullable', 'string', 'max:255'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.party_stock_item_id' => ['required', 'integer', Rule::exists('tenant.party_stock_items', 'id')->where('status', PartyStockItem::ACTIVE)],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
        ]);
        $lines = $data['lines'];
        unset($data['lines']);
        if (! empty($data['staff_id'])) {
            // A party person: their name and phone come from their record.
            $data['person_name'] = null;
            $data['person_phone'] = null;
        }

        $move = $this->stock->record(['type' => $type, ...$data], $lines, $request->user()?->getKey());

        return ApiResponse::success($this->presentMove($move), status: Status::HTTP_CREATED);
    }

    public function destroyMove(PartyStockMove $move): JsonResponse
    {
        $this->authorize('manage', PartyStockItem::class);
        $this->stock->remove($move);

        return ApiResponse::noContent();
    }

    public function movesPdf(Request $request, PartyStockPdf $pdf): Response
    {
        $this->authorize('viewAny', PartyStockItem::class);
        $moves = $this->filteredMoves($request)->limit(PartyStockPdf::MAX_MOVES)->get();

        return $this->pdfResponse($pdf->movesPdf($moves, $request->only(['type', 'date_from', 'date_to', 'item_id', 'staff_id', 'search'])), 'party-stock-moves');
    }

    /** Party people (HRM > Staff, not deleted) to pick as the giver or the receiver. */
    public function people(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('receive', PartyStockItem::class) || $user?->can('issue', PartyStockItem::class) || $user?->can('viewAny', PartyStockItem::class), 403);

        $people = Staff::query()->with('position:id,name')->whereIn('status', Staff::STATUSES_WORKING)
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'employee_code', 'phone', 'position_id'])
            ->map(fn (Staff $s) => ['id' => $s->id, 'name' => $s->fullName(), 'employee_code' => $s->employee_code, 'phone' => $s->phone, 'position' => $s->position?->name]);

        return ApiResponse::success($people);
    }

    // --- Helpers -------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function itemRows(Request $request): array
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(PartyStockItem::STATUSES)],
        ]);
        $items = PartyStockItem::query()
            ->when($data['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when(trim((string) ($data['search'] ?? '')) !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'ilike', '%'.trim((string) $data['search']).'%')
                ->orWhere('category', 'ilike', '%'.trim((string) $data['search']).'%')))
            ->orderBy('name')
            ->get();
        $balances = $this->stock->balances($items->pluck('id')->all());

        return $items->map(fn (PartyStockItem $i) => $this->presentItem($i, $balances[$i->id] ?? []))->values()->all();
    }

    /** @return array<string, mixed> */
    private function itemData(Request $request, ?PartyStockItem $item = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('tenant.party_stock_items', 'name')->ignore($item?->id)],
            'unit' => ['required', 'string', 'max:30'],
            'category' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::in(PartyStockItem::STATUSES)],
        ]);
    }

    /** @return Builder<PartyStockMove> */
    private function filteredMoves(Request $request): Builder
    {
        $data = $request->validate([
            'type' => ['nullable', Rule::in(PartyStockMove::TYPES)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'item_id' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:150'],
        ]);
        $term = trim((string) ($data['search'] ?? ''));

        return PartyStockMove::query()
            ->with(['lines.item', 'staff:id,first_name,last_name,employee_code,phone'])
            ->when($data['type'] ?? null, fn (Builder $q, string $t) => $q->where('type', $t))
            ->when($data['date_from'] ?? null, fn (Builder $q, string $d) => $q->whereDate('moved_on', '>=', $d))
            ->when($data['date_to'] ?? null, fn (Builder $q, string $d) => $q->whereDate('moved_on', '<=', $d))
            ->when($data['item_id'] ?? null, fn (Builder $q, int|string $id) => $q->whereHas('lines', fn (Builder $l) => $l->where('party_stock_item_id', (int) $id)))
            ->when($data['staff_id'] ?? null, fn (Builder $q, int|string $id) => $q->where('staff_id', (int) $id))
            ->when($term !== '', function (Builder $q) use ($term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn (Builder $w) => $w->where('person_name', 'ilike', $like)->orWhere('person_place', 'ilike', $like)
                    ->orWhere('purpose', 'ilike', $like)->orWhere('note', 'ilike', $like)
                    ->orWhereHas('staff', fn (Builder $s) => $s->where('first_name', 'ilike', $like)->orWhere('last_name', 'ilike', $like)));
            })
            ->orderByDesc('moved_on')->orderByDesc('id');
    }

    /** @param array{in?: float, out?: float, balance?: float} $balance */
    private function presentItem(PartyStockItem $item, array $balance): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'unit' => $item->unit,
            'category' => $item->category,
            'note' => $item->note,
            'status' => $item->status,
            'in' => $balance['in'] ?? 0.0,
            'out' => $balance['out'] ?? 0.0,
            'balance' => $balance['balance'] ?? 0.0,
        ];
    }

    /** @return array<string, mixed> */
    private function presentMove(PartyStockMove $move): array
    {
        return [
            'id' => $move->id,
            'type' => $move->type,
            'moved_on' => $move->moved_on->toDateString(),
            'staff_id' => $move->staff_id,
            'person_name' => $move->personName(),
            'person_phone' => $move->staff?->phone ?? $move->person_phone,
            'person_place' => $move->person_place,
            'purpose' => $move->purpose,
            'note' => $move->note,
            'lines' => $move->lines->map(fn (PartyStockMoveLine $l) => [
                'item_id' => $l->party_stock_item_id,
                'item_name' => $l->item?->name,
                'unit' => $l->item?->unit,
                'quantity' => (float) $l->quantity,
                'note' => $l->note,
            ])->values(),
            'created_at' => $move->created_at?->toIso8601String(),
        ];
    }

    private function pdfResponse(string $bytes, string $name): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }
}
