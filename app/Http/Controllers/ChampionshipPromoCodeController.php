<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\PromoCodes\IssuePromoCode;
use App\Enums\EntitlementMode;
use App\Enums\PromoCodeStatus;
use App\Models\Championship;
use App\Models\PromoCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * The organizer issues, lists and revokes the promo codes of a championship with Entitlements enabled.
 */
class ChampionshipPromoCodeController extends Controller
{
    /**
     * The codes of the championship by creation date: newest first, unless `direction=asc` asks for the oldest first.
     * `s` searches the code and the notes, e.g. a driver's name or an award.
     */
    public function index(Request $request, Championship $championship): View
    {
        $this->authorize('viewAny', PromoCode::class);

        abort_unless($championship->entitlements_enabled, 404);

        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        $search = mb_trim($request->string('s')->toString()) ?: null;

        return view('promo-code.index', [
            'championship' => $championship,
            'direction' => $direction,
            'search' => $search,
            'promoCodes' => $championship->promoCodes()
                ->when($search, function ($query, string $search) {
                    $pattern = '%'.addcslashes($search, '%_\\').'%';

                    $query->where(fn ($query) => $query
                        ->where('code', 'LIKE', $pattern)
                        ->orWhere('notes', 'LIKE', $pattern));
                })
                ->orderBy('created_at', $direction)
                ->orderBy('id', $direction)
                ->paginate(50)
                ->withQueryString(),
        ]);
    }

    /**
     * The form to issue a code.
     */
    public function create(Championship $championship): View
    {
        $this->authorize('create', PromoCode::class);

        abort_unless($championship->entitlements_enabled, 404);

        return view('promo-code.create', [
            'championship' => $championship,
        ]);
    }

    /**
     * Issue a code, then show its page to copy it or download its QR code. Balances are entered in euros and stored in
     * cents.
     */
    public function store(Request $request, Championship $championship, IssuePromoCode $issuePromoCode): RedirectResponse
    {
        $this->authorize('create', PromoCode::class);

        abort_unless($championship->entitlements_enabled, 404);

        $validated = $request->validate([
            'mode' => ['required', Rule::enum(EntitlementMode::class)],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000', Rule::when($request->input('mode') === EntitlementMode::Credit->value, 'integer')],
            'code' => ['nullable', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $mode = EntitlementMode::from($validated['mode']);

        $promoCode = $issuePromoCode(
            $championship,
            $request->user(),
            $mode,
            $mode->amountFromInput($validated['amount']),
            $validated['code'] ?? null,
            $validated['notes'] ?? null,
        );

        return to_route('championships.promo-codes.show', [$championship, $promoCode])
            ->with('flash.banner', __('Promo code :code issued.', ['code' => $promoCode->code]));
    }

    /**
     * The organizer's page of a code: why it was issued, who claimed it, for which Licence, and the registrations that
     * used it. The public page stays the one to hand out, with the QR code.
     */
    public function show(Championship $championship, PromoCode $promoCode): View
    {
        $this->authorize('view', $promoCode);

        abort_unless($championship->entitlements_enabled, 404);

        $promoCode->load(['createdBy', 'claimedBy', 'licence', 'creditedEnrollment', 'award.championship', 'entitlement.participants.race']);

        return view('promo-code.show', [
            'championship' => $championship,
            'promoCode' => $promoCode,
        ]);
    }

    /**
     * Download the QR code of the code's public page, as an SVG or a PNG, e.g. to print it on a prize voucher.
     */
    public function qrCode(Championship $championship, PromoCode $promoCode, string $format): Response
    {
        $this->authorize('view', $promoCode);

        abort_unless($championship->entitlements_enabled, 404);

        [$content, $contentType] = $format === 'png'
            ? [$promoCode->qrCodePng(), 'image/png']
            : [$promoCode->qrCodeSvgFile(), 'image/svg+xml'];

        return response($content, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, "promo-code-{$promoCode->code}.{$format}"),
        ]);
    }

    /**
     * The form to change the notes of a code.
     */
    public function edit(Championship $championship, PromoCode $promoCode): View
    {
        $this->authorize('update', $promoCode);

        abort_unless($championship->entitlements_enabled, 404);

        return view('promo-code.edit', [
            'championship' => $championship,
            'promoCode' => $promoCode,
        ]);
    }

    /**
     * Change the notes of a code, whatever its status: what it gives can't change.
     */
    public function update(Request $request, Championship $championship, PromoCode $promoCode): RedirectResponse
    {
        $this->authorize('update', $promoCode);

        abort_unless($championship->entitlements_enabled, 404);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $promoCode->update(['notes' => $validated['notes'] ?? null]);

        return to_route('championships.promo-codes.show', [$championship, $promoCode])
            ->with('flash.banner', __('Promo code :code updated.', ['code' => $promoCode->code]));
    }

    /**
     * Revoke an unclaimed code: nobody can claim it anymore. The code is kept, so its link says it was revoked.
     */
    public function destroy(PromoCode $promoCode): RedirectResponse
    {
        $this->authorize('delete', $promoCode);

        abort_unless($promoCode->championship->entitlements_enabled, 404);

        DB::transaction(function () use ($promoCode) {
            $locked = PromoCode::query()->whereKey($promoCode->getKey())->lockForUpdate()->firstOrFail();

            abort_unless($locked->status === PromoCodeStatus::Unclaimed, 403);

            $locked->update(['status' => PromoCodeStatus::Revoked]);
        });

        return back(fallback: route('championships.promo-codes.index', $promoCode->championship))
            ->with('flash.banner', __('Promo code :code revoked.', ['code' => $promoCode->code]));
    }

    /**
     * Restore a revoked code: it is unclaimed again, so anyone with it can claim it.
     */
    public function restore(PromoCode $promoCode): RedirectResponse
    {
        $this->authorize('restore', $promoCode);

        abort_unless($promoCode->championship->entitlements_enabled, 404);

        DB::transaction(function () use ($promoCode) {
            $locked = PromoCode::query()->whereKey($promoCode->getKey())->lockForUpdate()->firstOrFail();

            abort_unless($locked->status === PromoCodeStatus::Revoked, 403);

            $locked->update(['status' => PromoCodeStatus::Unclaimed]);
        });

        return back(fallback: route('championships.promo-codes.index', $promoCode->championship))
            ->with('flash.banner', __('Promo code :code restored.', ['code' => $promoCode->code]));
    }
}
