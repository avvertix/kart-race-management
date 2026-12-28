<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Data\HolderData;
use App\Data\RequiredDocument;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestPaymentStatus;
use App\Enums\LicenceRequestStatus;
use App\Models\LicenceRequest;
use App\Models\LicenceRequestDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\LaravelData\DataCollection;

/**
 * A draft renewal with nothing filled in.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\LicenceRequest>
 */
class LicenceRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => LicenceRequestStatus::Draft,
            'payment_status' => LicenceRequestPaymentStatus::AwaitingPrice,
            'validity_year' => LicenceRequest::validityYearFor(now()),
            'parents' => HolderData::collect([], DataCollection::class),
        ];
    }

    /**
     * The licence and holder sections filled in: an adult renewing an ACI NAZ E licence.
     */
    public function withLicenceAndHolder(?HolderData $holder = null): static
    {
        return $this->state(fn (array $attributes) => [
            'provider' => LicenceProvider::Aci,
            'licence_type' => 'naz-e',
            'is_first_licence' => false,
            'previous_licence_number' => (string) fake()->numberBetween(100000, 999999),
            'holder' => $holder ?? LicenceFactory::holder(),
        ]);
    }

    /**
     * The holder had no licence last year. Apply it after the states filling in the licence.
     */
    public function firstLicence(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_first_licence' => true,
            'previous_licence_number' => null,
        ]);
    }

    /**
     * An underage holder with one parent.
     */
    public function underage(): static
    {
        $holder = LicenceFactory::holder('Luca', 'Rossi');
        $holder->birth_date = now()->subYears(12)->toDateString();

        return $this->withLicenceAndHolder($holder)->state(fn (array $attributes) => [
            'parents' => HolderData::collect([LicenceFactory::holder('Mario', 'Rossi')], DataCollection::class),
        ]);
    }

    public function submitted(): static
    {
        return $this->withLicenceAndHolder()->state(fn (array $attributes) => [
            'status' => LicenceRequestStatus::Submitted,
            'submitted_at' => now(),
            'details_saved_at' => now(),
        ]);
    }

    /**
     * The organizer viewed the licence, the holder and the parents.
     */
    public function withDetailsViewed(): static
    {
        return $this->state(fn (array $attributes) => [
            'details_viewed_at' => now(),
            'changed_sections' => [],
        ]);
    }

    /**
     * Nothing was missing from the request at some point: it can no longer be deleted.
     */
    public function completed(): static
    {
        return $this->submitted()->state(fn (array $attributes) => [
            'completed_at' => now(),
        ]);
    }

    /**
     * The organizer viewed everything and verified the request.
     */
    public function verified(): static
    {
        return $this->completed()->withDetailsViewed()->state(fn (array $attributes) => [
            'status' => LicenceRequestStatus::Verified,
            'verified_at' => now(),
        ]);
    }

    /**
     * Every document and form the request asks for uploaded, waiting for review.
     */
    public function withAllDocuments(): static
    {
        return $this->afterCreating(function (LicenceRequest $licenceRequest) {
            $licenceRequest->allRequiredDocuments()
                ->each(fn (RequiredDocument $required) => LicenceRequestDocument::factory()->for($licenceRequest)->create([
                    'document' => $required->document,
                    'parent_index' => $required->parentIndex,
                ]));

            $licenceRequest->unsetRelation('documents');
        });
    }

    /**
     * The organizer set the amount, in cents, and waits for the payment.
     */
    public function awaitingPayment(int $amount = 5000): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_status' => LicenceRequestPaymentStatus::AwaitingPayment,
            'amount' => $amount,
            'priced_at' => now(),
        ]);
    }
}
