<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CalculateAwardRanking;
use App\Actions\PromoCodes\IssueAwardPrizeCodes;
use App\Enums\EntitlementMode;
use App\Models\Championship;
use App\Models\ChampionshipAward;
use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The organizer rewards the top positions of an award, usually of a past championship, with promo codes to use in a
 * championship with Entitlements enabled, usually the next one. Each position has its own prize.
 */
class AwardPrizeCodeController extends Controller
{
    /**
     * The most positions that can be rewarded at once.
     */
    private const MAX_POSITIONS = 30;

    /**
     * The drivers proposed for the top positions, those who didn't qualify labelled, the prize to give to each and the
     * codes already issued.
     */
    public function create(Request $request, ChampionshipAward $award, IssueAwardPrizeCodes $issueAwardPrizeCodes, CalculateAwardRanking $calculateAwardRanking): View
    {
        $this->authorizePrizes($award);

        $positions = min(
            max(1, (int) $request->query('positions', (string) ($award->isCategoryAward() ? 3 : 6))),
            self::MAX_POSITIONS,
        );

        $issued = PromoCode::query()->with('championship')->where('championship_award_id', $award->getKey())->get()->keyBy('award_position');

        $ranking = $issueAwardPrizeCodes->ranking($award);

        return view('award.prize-codes', [
            'championship' => $award->championship,
            'award' => $award,
            'positions' => $positions,
            'winners' => IssueAwardPrizeCodes::candidates($ranking, $positions)
                ->union($ranking->only($issued->keys()->all()))
                ->sortBy(fn (array $entry, int $position): array => [-$entry['total_points'], $position]),
            'issued' => $issued,
            'championships' => $this->championshipsFor($award),
            'hasUnpublishedResults' => $this->totals($calculateAwardRanking($award, publishedOnly: true)) !== $this->totals($calculateAwardRanking($award, publishedOnly: false)),
        ]);
    }

    /**
     * Issue the codes of the positions with a prize; a position left empty or at zero gets none.
     */
    public function store(Request $request, ChampionshipAward $award, IssueAwardPrizeCodes $issueAwardPrizeCodes): RedirectResponse
    {
        $this->authorizePrizes($award);

        $championships = $this->championshipsFor($award);

        $validated = $request->validate([
            'championship' => ['required', 'string', Rule::in($championships->pluck('uuid')->all())],
            'mode' => ['required', Rule::enum(EntitlementMode::class)],
            'prizes' => ['required', 'array', 'max:'.self::MAX_POSITIONS],
            'prizes.*.racer_hash' => ['required', 'string'],
            'prizes.*.amount' => ['nullable', 'numeric', 'min:0', 'max:100000', Rule::when($request->input('mode') === EntitlementMode::Credit->value, 'integer')],
        ], [
            'championship.required' => __('Choose the championship the prizes are for.'),
        ]);

        $mode = EntitlementMode::from($validated['mode']);

        /** @var array<int|string, array{racer_hash: string, amount: ?string}> $submitted */
        $submitted = $validated['prizes'];

        $prizes = collect($submitted)
            ->reject(fn (array $prize): bool => blank($prize['amount'] ?? null) || (float) $prize['amount'] === 0.0)
            ->mapWithKeys(fn (array $prize, int|string $position): array => [(int) $position => [
                'racer_hash' => $prize['racer_hash'],
                'amount' => $mode->amountFromInput($prize['amount']),
            ]])
            ->all();

        $issued = $issueAwardPrizeCodes($award, $championships->firstWhere('uuid', $validated['championship']), $request->user(), $mode, $prizes);

        return to_route('awards.prize-codes.create', $award)
            ->with('flash.banner', trans_choice(':count prize code issued.|:count prize codes issued.', $issued->count(), ['count' => $issued->count()]));
    }

    /**
     * Seeing the award and issuing promo codes.
     */
    private function authorizePrizes(ChampionshipAward $award): void
    {
        $this->authorize('view', $award);
        $this->authorize('create', PromoCode::class);
    }

    /**
     * The championships the prizes can be used in: those using promo codes that start with or after the award's one,
     * soonest first.
     *
     * @return Collection<int, Championship>
     */
    private function championshipsFor(ChampionshipAward $award): Collection
    {
        return Championship::query()
            ->where('entitlements_enabled', true)
            ->where('start_at', '>=', $award->championship->start_at)
            ->orderBy('start_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The total points of each driver, to tell whether results not yet published change the ranking.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $ranking
     * @return array<string, float|int>
     */
    private function totals(\Illuminate\Support\Collection $ranking): array
    {
        return $ranking->mapWithKeys(fn (array $entry): array => [$entry['racer_hash'] => $entry['total_points']])->sortKeys()->all();
    }
}
