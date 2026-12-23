<?php

declare(strict_types=1);

namespace App\Services\Party;

use App\Models\PartyStockItem;
use App\Models\PartyStockMove;
use App\Models\Staff;
use App\Services\Pdf\BrowsershotRenderer;
use App\Services\Pdf\KhmerFont;
use App\Services\Pdf\PdfImageEncoder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Political Party > Gift stock PDFs: the stock (each item with what came
 * in, went out and is left) and the movements (gifts received or given out,
 * by date and person, with the total of each item at the end).
 */
final class PartyStockPdf
{
    /** A movements PDF past this many is too long to print; narrow the filters. */
    public const MAX_MOVES = 3000;

    public function __construct(
        private readonly TenantContext $context,
        private readonly BrowsershotRenderer $renderer,
    ) {}

    /** @param list<array<string, mixed>> $items PartyStockController::itemRows() */
    public function stockHtml(array $items): string
    {
        return view('pdf.party-stock', [...$this->common(), 'items' => $items])->render();
    }

    public function stockPdf(array $items): string
    {
        return $this->renderer->render($this->stockHtml($items), 'A4', 10);
    }

    /**
     * @param  Collection<int, PartyStockMove>  $moves  with lines.item and staff, newest first
     * @param  array<string, mixed>  $filters
     */
    public function movesHtml(Collection $moves, array $filters): string
    {
        $type = $filters['type'] ?? null;
        $date = fn (?string $iso) => $iso ? Carbon::parse($iso)->format('d-m-Y') : '';

        $totals = [];
        foreach ($moves as $move) {
            foreach ($move->lines as $line) {
                $t = &$totals[$line->party_stock_item_id];
                $t ??= ['name' => $line->item?->name, 'unit' => $line->item?->unit, 'in' => 0.0, 'out' => 0.0];
                $t[$move->type] = round($t[$move->type] + (float) $line->quantity, 2);
                unset($t);
            }
        }
        uasort($totals, fn ($a, $b) => strcmp((string) $a['name'], (string) $b['name']));

        $scope = array_values(array_filter([
            filled($filters['date_from'] ?? null) || filled($filters['date_to'] ?? null)
                ? __('party_stock.period').': '.($date($filters['date_from'] ?? null) ?: '…').' – '.($date($filters['date_to'] ?? null) ?: '…') : null,
            filled($filters['item_id'] ?? null) ? __('party_stock.item').': '.(PartyStockItem::query()->find((int) $filters['item_id'])?->name ?? '—') : null,
            filled($filters['staff_id'] ?? null) ? __('party_stock.person').': '.(Staff::query()->find((int) $filters['staff_id'])?->fullName() ?? '—') : null,
            filled($filters['search'] ?? null) ? __('party_stock.search').': '.$filters['search'] : null,
        ]));

        return view('pdf.party-stock-moves', [
            ...$this->common(),
            'title' => match ($type) {
                PartyStockMove::IN => __('party_stock.received_title'),
                PartyStockMove::OUT => __('party_stock.issued_title'),
                default => __('party_stock.moves_title'),
            },
            'showType' => ! in_array($type, PartyStockMove::TYPES, true),
            'showIn' => $type !== PartyStockMove::OUT,
            'showOut' => $type !== PartyStockMove::IN,
            'scope' => $scope,
            'moves' => $moves,
            'totals' => array_values($totals),
            'cut' => $moves->count() >= self::MAX_MOVES,
            'date' => $date,
        ])->render();
    }

    public function movesPdf(Collection $moves, array $filters): string
    {
        return $this->renderer->render($this->movesHtml($moves, $filters), 'A4', 10, landscape: true);
    }

    /** @return array<string, mixed> */
    private function common(): array
    {
        $tenant = $this->context->getOrFail();

        return [
            'tenant' => $tenant,
            'logoDataUri' => PdfImageEncoder::dataUri($tenant->logoPath()),
            'khmerFontRegular' => KhmerFont::dataUri('Regular'),
            'khmerFontBold' => KhmerFont::dataUri('Bold'),
            'qty' => fn ($v) => PartyStockService::number((float) $v),
            'generatedAt' => now($tenant->timezone ?: 'Asia/Phnom_Penh')->format('d-m-Y H:i'),
        ];
    }
}
