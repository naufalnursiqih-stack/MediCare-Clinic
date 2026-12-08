<?php

namespace App\Http\Controllers\Cms\Finance;

use App\Enums\PriceChangeType;
use App\Http\Controllers\Controller;
use App\Models\PriceChangeLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Riwayat Perubahan Harga: siapa mengubah harga apa, dari berapa ke berapa, kapan, dan alasannya.
 * Hanya dibaca; catatan tidak bisa diubah atau dihapus.
 */
class PriceHistoryController extends Controller
{
    private const PER_PAGE = 25;

    public function __invoke(Request $request): Response
    {
        $type = PriceChangeType::tryFrom((string) $request->query('type'));
        $search = trim((string) $request->query('search'));
        $from = $this->date($request->query('from'));
        $until = $this->date($request->query('until'));

        $logs = PriceChangeLog::query()
            ->when($type, fn ($query) => $query->where('type', $type))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw('LOWER(subject) LIKE ?', ['%'.mb_strtolower($search).'%'])
                ->orWhereRaw('LOWER(changed_by) LIKE ?', ['%'.mb_strtolower($search).'%'])))
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($until, fn ($query) => $query->where('created_at', '<=', $until->endOfDay()))
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('cms/finance/price-history', [
            'logs' => [
                'items' => collect($logs->items())->map(fn (PriceChangeLog $log) => $log->toRow()),
                'meta' => ['page' => $logs->currentPage(), 'totalPages' => $logs->lastPage(), 'total' => $logs->total(), 'limit' => $logs->perPage()],
            ],
            'filters' => array_filter([
                'type' => $type?->value,
                'search' => $search,
                'from' => $from?->toDateString(),
                'until' => $until?->toDateString(),
            ]),
            'types' => collect(PriceChangeType::cases())->map(fn (PriceChangeType $type) => ['value' => $type->value, 'label' => $type->label()]),
        ]);
    }

    private function date(mixed $value): ?Carbon
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value) : null;
    }
}
