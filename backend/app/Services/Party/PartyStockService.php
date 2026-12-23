<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\PartyStockItem;
use App\Models\PartyStockMove;
use App\Models\PartyStockMoveLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Political Party > Gift stock. An item's stock is what came in minus what
 * went out. An issue can never take more than is in stock, and deleting a
 * receipt can never leave less than nothing (the issues after it would have
 * had nothing to give). Both lock the items they touch first.
 */
final class PartyStockService
{
    /**
     * In, out and in stock per item id.
     *
     * @param  list<int>|null  $itemIds  null: every item
     * @return array<int, array{in: float, out: float, balance: float}>
     */
    public function balances(?array $itemIds = null): array
    {
        $rows = PartyStockMoveLine::query()
            ->join('party_stock_moves', 'party_stock_moves.id', '=', 'party_stock_move_lines.party_stock_move_id')
            ->when($itemIds !== null, fn ($q) => $q->whereIn('party_stock_item_id', $itemIds ?: [0]))
            ->groupBy('party_stock_item_id')
            ->selectRaw("party_stock_item_id, SUM(CASE WHEN party_stock_moves.type = 'in' THEN quantity ELSE 0 END) AS qty_in, SUM(CASE WHEN party_stock_moves.type = 'out' THEN quantity ELSE 0 END) AS qty_out")
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $in = round((float) $r->qty_in, 2);
            $gone = round((float) $r->qty_out, 2);
            $out[(int) $r->party_stock_item_id] = ['in' => $in, 'out' => $gone, 'balance' => round($in - $gone, 2)];
        }

        return $out;
    }

    /**
     * A receipt or an issue with its lines.
     *
     * @param  array{type: string, moved_on: string, staff_id?: int|null, person_name?: string|null, person_phone?: string|null, person_place?: string|null, purpose?: string|null, note?: string|null}  $data
     * @param  list<array{party_stock_item_id: int, quantity: float|int|string, note?: string|null}>  $lines
     */
    public function record(array $data, array $lines, ?int $by): PartyStockMove
    {
        return DB::connection('tenant')->transaction(function () use ($data, $lines, $by) {
            // Same item twice on one move: one line.
            $qty = [];
            $notes = [];
            foreach ($lines as $line) {
                $id = (int) $line['party_stock_item_id'];
                $qty[$id] = round(($qty[$id] ?? 0) + (float) $line['quantity'], 2);
                $notes[$id] ??= $line['note'] ?? null;
            }

            $items = PartyStockItem::query()->whereKey(array_keys($qty))->lockForUpdate()->get()->keyBy('id');
            if ($data['type'] === PartyStockMove::OUT) {
                $have = $this->balances(array_keys($qty));
                $short = [];
                foreach ($qty as $id => $q) {
                    $left = $have[$id]['balance'] ?? 0.0;
                    if ($q > $left + 0.001) {
                        $short[] = __(':item: only :left :unit in stock', ['item' => $items[$id]->name, 'left' => self::number($left), 'unit' => $items[$id]->unit]);
                    }
                }
                if ($short !== []) {
                    throw ValidationException::withMessages(['lines' => __('Not enough in stock — :list.', ['list' => implode('; ', $short)])]);
                }
            }

            $move = PartyStockMove::query()->create([...$data, 'created_by' => $by]);
            foreach ($qty as $id => $q) {
                $move->lines()->create(['party_stock_item_id' => $id, 'quantity' => $q, 'note' => $notes[$id]]);
            }

            return $move->load(['lines.item', 'staff']);
        });
    }

    /** Deletes a move; a receipt only while what it brought in is still in stock. */
    public function remove(PartyStockMove $move): void
    {
        DB::connection('tenant')->transaction(function () use ($move) {
            $move->load('lines.item');
            $ids = $move->lines->pluck('party_stock_item_id')->unique()->values()->all();
            PartyStockItem::query()->whereKey($ids)->lockForUpdate()->get();

            if ($move->type === PartyStockMove::IN) {
                $have = $this->balances($ids);
                $short = [];
                foreach ($move->lines->groupBy('party_stock_item_id') as $id => $group) {
                    $q = (float) $group->sum('quantity');
                    if ($q > ($have[$id]['balance'] ?? 0) + 0.001) {
                        $short[] = $group->first()->item->name;
                    }
                }
                if ($short !== []) {
                    throw ValidationException::withMessages(['move' => __('Some of it was already given out (:list): delete those issues first.', ['list' => implode(', ', $short)])]);
                }
            }

            $move->delete();
        });
    }

    /** 12 for 12.00, 2.5 for 2.50. */
    public static function number(float|int|string $value): string
    {
        $text = number_format((float) $value, 2);

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
