<?php

declare(strict_types=1);

namespace App\Actions\PromoCodes;

use App\Actions\CalculateAwardRanking;
use App\Enums\EntitlementMode;
use App\Models\Championship;
use App\Models\ChampionshipAward;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IssueAwardPrizeCodes
{
    public function __construct(
        private CalculateAwardRanking $calculateAwardRanking,
        private IssuePromoCode $issuePromoCode,
    ) {}

    /**
     * Issue one unclaimed code for each prize, for the championship the prizes can be used in, usually the next one. All
     * prizes are of the same kind, race fees or a balance, and each position has its own amount. The codes are not
     * claimed for the winners' licences: the organizer hands them out.
     *
     * @param  array<int, array{racer_hash: string, amount: int}>  $prizes  By position, from 1: the driver the organizer
     *                                                                      saw at that position and the amount, in race fees or cents
     * @return Collection<int, PromoCode>
     *
     * @throws ValidationException when the championship doesn't use promo codes, a position already has its code or the
     *                             ranking changed since the organizer saw it
     */
    public function __invoke(ChampionshipAward $award, Championship $championship, User $organizer, EntitlementMode $mode, array $prizes): Collection
    {
        if (! $championship->entitlements_enabled) {
            throw ValidationException::withMessages(['championship' => __('The championship doesn\'t accept promo codes.')]);
        }

        if ($prizes === []) {
            throw ValidationException::withMessages(['prizes' => __('Give a prize to at least one position.')]);
        }

        return DB::transaction(function () use ($award, $championship, $organizer, $mode, $prizes) {
            ChampionshipAward::query()->whereKey($award->getKey())->lockForUpdate()->firstOrFail();

            $winners = $this->ranking($award);

            $issued = PromoCode::query()->where('championship_award_id', $award->getKey())->pluck('award_position')->all();

            ksort($prizes);

            return collect($prizes)->map(function (array $prize, int $position) use ($award, $championship, $organizer, $mode, $winners, $issued) {
                if (in_array($position, $issued, true)) {
                    throw ValidationException::withMessages(["prizes.{$position}" => __('The prize for position :position was already issued.', ['position' => $position])]);
                }

                $winner = $winners->get($position);

                if ($winner === null || $winner['racer_hash'] !== $prize['racer_hash']) {
                    throw ValidationException::withMessages(['prizes' => __('The ranking changed since you opened the page: check the winners again.')]);
                }

                $promoCode = ($this->issuePromoCode)($championship, $organizer, $mode, $prize['amount'], notes: self::notes($award, $position, $winner));

                $promoCode->forceFill(['championship_award_id' => $award->getKey(), 'award_position' => $position])->save();

                return $promoCode;
            })->values();
        });
    }

    /**
     * The drivers to propose for the top `$positions` prizes, keyed by their position in the ranking, by points: the first
     * qualified drivers, and those who didn't qualify but whose points would have put them among them, so the organizer
     * decides whether to reward them anyway.
     *
     * @param  Collection<int, array<string, mixed>>  $ranking  The award's ranking, see ranking()
     * @return Collection<int, array<string, mixed>>
     */
    public static function candidates(Collection $ranking, int $positions): Collection
    {
        $qualified = $ranking->filter(fn (array $entry) => $entry['qualified'] ?? true)->take($positions);

        $lowestQualifiedPoints = $qualified->count() < $positions ? null : $qualified->last()['total_points'];

        $notQualified = $ranking
            ->reject(fn (array $entry) => $entry['qualified'] ?? true)
            ->filter(fn (array $entry): bool => $lowestQualifiedPoints === null || $entry['total_points'] >= $lowestQualifiedPoints)
            ->take($positions);

        return $qualified->union($notQualified)
            ->sortBy(fn (array $entry, int $position): array => [-$entry['total_points'], $position]);
    }

    /**
     * The ranking keyed by position from 1, as the organizer sees it on the award's page, with results not yet published.
     * Drivers who raced fewer races than a best N award requires come after the qualified ones, with `qualified` false.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function ranking(ChampionshipAward $award): Collection
    {
        return ($this->calculateAwardRanking)($award, publishedOnly: false)
            ->values()
            ->keyBy(fn (array $entry, int $index): int => $index + 1);
    }

    /**
     * Why the code was issued, e.g. "Overall - 2026 Championship, position 1: Mario Rossi (12)".
     *
     * @param  array<string, mixed>  $winner
     */
    private static function notes(ChampionshipAward $award, int $position, array $winner): string
    {
        return __(':award - :championship, position :position: :name (:bib)', [
            'award' => $award->name,
            'championship' => $award->championship->title,
            'position' => $position,
            'name' => "{$winner['first_name']} {$winner['last_name']}",
            'bib' => $winner['bib'],
        ]);
    }
}
