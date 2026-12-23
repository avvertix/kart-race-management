<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\CalculateParticipationCost;
use App\Data\RegistrationCostData;
use App\Events\ParticipantUpdated;
use App\Listeners\ApplyBonusToParticipant;
use App\Listeners\ApplyEntitlementToParticipant;
use App\Models\Participant;
use App\Models\Race;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Pipeline;
use Illuminate\Support\Facades\Storage;
use LogicException;

class RecalculateParticipantCost extends Command
{
    protected $signature = 'participants:recalculate-cost
                            {race : The UUID of the race}
                            {--dry-run : Preview changes without saving}
                            {--notify-participant : Send update notification to participants whose cost changed}
                            {--json : Output a JSON array of participant UUIDs whose cost changed}';

    protected $description = 'Recalculate and optionally save participation cost for all participants in a race';

    public function handle(): int
    {
        $race = Race::where('uuid', $this->argument('race'))->first();

        if (! $race) {
            $this->error("Race [{$this->argument('race')}] not found.");

            return Command::FAILURE;
        }

        if ($race->isCancelled()) {
            $this->error("Race [{$race->uuid}] is cancelled: its costs cannot be recalculated.");

            return Command::FAILURE;
        }

        $isDryRun = $this->option('dry-run');

        $this->line($isDryRun
            ? 'Dry-run mode — no changes will be saved.'
            : "Recalculating costs for race: {$race->title}"
        );

        $participants = Participant::where('race_id', $race->id)
            ->with(['racingCategory', 'championship', 'bonuses'])
            ->get()
            ->each(fn (Participant $participant) => $participant->setRelation('race', $race));

        if ($participants->isEmpty()) {
            $this->warn('No participants found for this race.');

            return Command::SUCCESS;
        }

        $rows = [];
        $changedCount = 0;
        $changedIds = [];

        foreach ($participants as $participant) {
            $savedCost = $participant->cost;

            $newCost = $isDryRun
                ? $participant->calculateParticipationCost(currentPrices: true)
                : $this->recalculate($participant, $race);

            $newTotal = $newCost->total();

            $changed = $savedCost?->details()->all() !== $newCost->details()->all();

            if ($changed) {
                $changedCount++;
                $changedIds[] = $participant->uuid;
            }

            $rows[] = [
                $participant->bib,
                $participant->full_name,
                $savedCost !== null ? number_format($savedCost->total() / 100, 2) : '—',
                number_format($newTotal / 100, 2),
                $changed ? '<comment>yes</comment>' : 'no',
                $participant->payment_confirmed_at?->toDateString(),
                $participant->id,
            ];

            if (! $isDryRun && $changed && $this->option('notify-participant')) {
                $participant->sendUpdateParticipantNotification();
            }
        }

        $this->table(
            ['BIB', 'Participant', 'Saved cost', 'Recalculated cost', 'Changed', 'Payment confirmed', 'Participation id'],
            $rows
        );

        $this->line("{$changedCount} of {$participants->count()} participant(s) have a different cost.");

        if ($isDryRun && $changedCount > 0) {
            $this->warn('Run without --dry-run to apply the changes.');
        }

        if ($this->option('json')) {
            Storage::put('changed-participants.json', json_encode($changedIds));
        }

        return Command::SUCCESS;
    }

    /**
     * Recalculate and save the cost with the prices in force now, as an update that changes the category does: the saved
     * fee and tires are forgotten, and the Bonus and Entitlement uses are applied or fitted to the current fee.
     */
    private function recalculate(Participant $participant, Race $race): RegistrationCostData
    {
        $participant->cost = null;

        Pipeline::send(new ParticipantUpdated($participant, $race, categoryChanged: false, licenceChanged: false))
            ->through([
                ApplyBonusToParticipant::class,
                ApplyEntitlementToParticipant::class,
                CalculateParticipationCost::class,
            ])
            ->thenReturn();

        return $participant->cost ?? throw new LogicException("The cost of participant [{$participant->uuid}] was not calculated.");
    }
}
