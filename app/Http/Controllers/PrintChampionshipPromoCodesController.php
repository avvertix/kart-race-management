<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Championship;
use App\Models\PromoCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Print promo codes as an A4 PDF to hand out, e.g. as prize vouchers: one code, the codes selected in the listing, or
 * all the codes matching the listing's search. Codes are stacked on the page, each with its QR code, and separated by
 * a line to cut along.
 */
class PrintChampionshipPromoCodesController extends Controller
{
    public function __invoke(Request $request, Championship $championship): Response
    {
        $this->authorize('viewAny', PromoCode::class);

        abort_unless($championship->entitlements_enabled, 404);

        $validated = $request->validate([
            'codes' => ['nullable', 'array', 'max:500'],
            'codes.*' => ['string'],
            's' => ['nullable', 'string'],
            'direction' => ['nullable', 'string'],
        ]);

        $direction = ($validated['direction'] ?? null) === 'asc' ? 'asc' : 'desc';

        $promoCodes = $championship->promoCodes()
            ->when($validated['codes'] ?? null, fn ($query, array $codes) => $query->whereIn('ulid', $codes))
            ->matching(mb_trim($validated['s'] ?? ''))
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->get();

        abort_if($promoCodes->isEmpty(), 404);

        $filename = $promoCodes->count() === 1
            ? "promo-code-{$promoCodes->first()->code}"
            : Str::slug('promo-codes-'.$championship->title);

        return Pdf::loadView('prints.promo-codes', [
            'championship' => $championship,
            'promoCodes' => $promoCodes,
        ])
            ->setPaper('a4')
            ->addInfo([
                'Title' => "{$filename}.pdf",
                'Author' => config('app.name'),
                'Creator' => config('app.name'),
                'PDFProducer' => config('app.name'),
            ])
            ->stream("{$filename}.pdf");
    }
}
