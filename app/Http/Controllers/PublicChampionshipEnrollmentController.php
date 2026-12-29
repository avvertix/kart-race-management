<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Enrollments\SubmitEnrollment;
use App\Actions\TransferParticipationLicence;
use App\Models\Championship;
use App\Models\DriverLicence;
use App\Models\Enrollment;
use App\Models\EnrollmentOption;
use App\Models\Participant;
use App\Support\EnrollmentProgress;
use App\Support\EnrollmentSubjects;
use App\Support\LicenceCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The public page of a championship that drivers can enroll in.
 */
class PublicChampionshipEnrollmentController extends Controller
{
    /**
     * The enrollment period and price, and for a signed-in User their Enrollments and the stepped form to enroll: what
     * to enroll, the Competitor when underage, what to pay, the race number when reserved, and a review.
     */
    public function show(Request $request, Championship $championship): View
    {
        $settings = $championship->enrollment;

        abort_unless($settings->enabled, 404);

        $user = $request->user();

        $options = $championship->enrollmentOptions()->offered()->get();

        $myEnrollments = $user === null ? collect() : $championship->enrollments()
            ->where('user_id', $user->getKey())
            ->with(['licence', 'licenceRequest.documents', 'licenceRequest.changeRequests', 'reservations', 'payments', 'option', 'competitorLicence'])
            ->latest()
            ->get();

        return view('public-championship.enrollment', [
            'championship' => $championship,
            'settings' => $settings,
            'activeEnrollments' => $myEnrollments->filter(fn (Enrollment $enrollment) => $enrollment->status->isActive())->values(),
            'closedEnrollments' => $myEnrollments->reject(fn (Enrollment $enrollment) => $enrollment->status->isActive())->values(),
            'progress' => $myEnrollments->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->getKey() => EnrollmentProgress::of($enrollment, $user)]),
            'subjects' => $user === null ? collect() : EnrollmentSubjects::for($user, $championship),
            'paymentOptions' => $this->paymentOptions($options),
            'unavailableCategories' => $this->unavailableCategories($championship, $options),
            'competitorLicences' => $user === null ? collect() : Enrollment::competitorCandidates($championship, $user, null),
            'renewalPrice' => LicenceCatalogue::renewalPriceLabel(),
            'hasLicencesFromRaces' => $user !== null && TransferParticipationLicence::candidates($user)
                ->contains(fn (Participant $participation): bool => TransferParticipationLicence::validityYear($participation) >= $championship->start_at->year),
        ]);
    }

    /**
     * Submit the Enrollment, then pay for it when not free. The `subject` input names what is enrolled, as
     * `licence:<ulid>` or `licence_request:<ulid>`.
     */
    public function store(Request $request, Championship $championship, SubmitEnrollment $submitEnrollment): RedirectResponse
    {
        abort_unless($championship->enrollment->enabled, 404);

        $this->authorize('create', Enrollment::class);

        [$kind, $ulid] = array_pad(explode(':', (string) $request->input('subject'), 2), 2, null);

        $enrollment = $submitEnrollment($request->user(), $championship, [
            'licence' => $kind === 'licence' ? $ulid : null,
            'licence_request' => $kind === 'licence_request' ? $ulid : null,
            'renew' => $kind === 'renew' ? $ulid : null,
            'had_licence' => $request->input('had_licence'),
            'competitor_licence' => $request->input('competitor_licence'),
            'option' => $request->input('option'),
            'bib' => $request->input('bib'),
        ]);

        return to_route('my-enrollments.show', $enrollment)->with('enrollment.arrival', 'enrolled');
    }

    /**
     * The options offered to drivers, with whether each is paid, reserves a race number, covers the licence renewal, is
     * paid only after the organizer's go-ahead for a first licence, and the licence categories it is limited to (empty for any).
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, EnrollmentOption>  $options
     * @return Collection<int, array{value: string, label: string, title: string, amount: string, description: ?string, terms: list<string>, raceFeeDiscountNote: ?string, pays: bool, grantsNumber: bool, coversRenewal: bool, firstLicenceWaits: bool, categories: array<int, int>}>
     */
    private function paymentOptions(\Illuminate\Database\Eloquent\Collection $options): Collection
    {
        return $options->toBase()->map(fn (EnrollmentOption $option): array => [
            'value' => $option->ulid,
            'label' => $option->title.' · '.$option->amountLabel(),
            'title' => $option->title,
            'amount' => $option->amountLabel(),
            'description' => $option->description,
            'terms' => $option->termsForDrivers(),
            'raceFeeDiscountNote' => $option->raceFeeDiscountNote(),
            'pays' => ! $option->isFree(),
            'grantsNumber' => $option->reserves_race_number,
            'coversRenewal' => $option->covers_licence_renewal,
            'firstLicenceWaits' => ! $option->isFree() && ! $option->hasCertainLicencePrice(),
            'categories' => $option->licence_categories ?? [],
        ])->values();
    }

    /**
     * The licence categories none of the options is offered to, by value: what to tell the driver, and the link to write
     * to the organizer about it, null when the instance has no organizer email.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, EnrollmentOption>  $options
     * @return Collection<int, array{message: string, contactUrl: ?string}>
     */
    private function unavailableCategories(Championship $championship, \Illuminate\Database\Eloquent\Collection $options): Collection
    {
        if ($options->isEmpty()) {
            return collect();
        }

        $accepted = $options->toBase()
            ->flatMap(fn (EnrollmentOption $option): array => $option->licenceCategories())
            ->unique()
            ->map(fn (DriverLicence $category): string => $category->localizedName())
            ->join(', ');

        $email = config('races.organizer.email');

        return collect(DriverLicence::cases())
            ->reject(fn (DriverLicence $category): bool => $options->contains(fn (EnrollmentOption $option): bool => $option->isFor($category)))
            ->mapWithKeys(fn (DriverLicence $category): array => [$category->value => [
                'message' => trans_choice('The option is for this licence type: :accepted. You selected a driver with: :selected.|The options are for these licence types: :accepted. You selected a driver with: :selected.', $options->count(), [
                    'accepted' => $accepted,
                    'selected' => $category->localizedName(),
                ]),
                'contactUrl' => filled($email) ? "mailto:{$email}?subject=".rawurlencode((string) __('Enrollment in :championship with licence type :type', [
                    'championship' => $championship->title,
                    'type' => $category->localizedName(),
                ])) : null,
            ]]);
    }
}
