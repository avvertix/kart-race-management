<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\LicenceRequests\SaveLicenceRequestDetails;
use App\Actions\LicenceRequests\StoreLicenceRequestUpload;
use App\Data\HolderData;
use App\Data\LicenceTypeData;
use App\Data\RequiredDocument;
use App\Enums\LicenceDocumentKind;
use App\Enums\LicenceProvider;
use App\Enums\LicenceRequestSection;
use App\Enums\LicenceRequestStatus;
use App\Models\Enrollment;
use App\Models\LicenceRequest;
use App\Rules\LicenseNumberValidationRule;
use App\Support\EnrollmentProgress;
use App\Support\LicenceCatalogue;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The sections of a Licence Request on the driver's checklist, each opened and saved in place: on the page of the request
 * and on the one of the Enrollment waiting for it. The organizer sees each change once the holder is saved. Read only
 * once the request is verified, and for who can view the request without being its requester.
 */
class LicenceRequestForm extends Component
{
    use WithFileUploads;

    public LicenceRequest $licenceRequest;

    /**
     * The Enrollment whose page shows the checklist, null on the page of the request.
     */
    public ?Enrollment $enrollment = null;

    /**
     * The open section, empty when none is.
     */
    public string $openSection = '';

    /**
     * Whether the holder had a licence last year: "yes", "no", or empty until answered.
     */
    public string $hadLicence = '';

    public string $provider = '';

    public string $licenceType = '';

    /**
     * Whether an ACI driver licence leaves out the competitor licence, which it includes otherwise.
     */
    public bool $driverOnly = false;

    public string $previousLicenceNumber = '';

    /** @var array<string, mixed> */
    public array $holder = [];

    /** @var array<int, array<string, mixed>> */
    public array $parents = [];

    /**
     * Files picked for upload, by required document key.
     *
     * @var array<string, UploadedFile|null>
     */
    public array $files = [];

    /**
     * Whether the holder was just saved for the first time, handing the request to the organizer.
     */
    public bool $isJustHandedOver = false;

    /**
     * @param  bool  $opensFirst  whether to start with the first section waiting for the driver open
     */
    public function mount(LicenceRequest $licenceRequest, ?Enrollment $enrollment = null, bool $opensFirst = true): void
    {
        $this->authorize('view', $licenceRequest);

        $this->licenceRequest = $licenceRequest;
        $this->enrollment = $enrollment;

        $this->hadLicence = match (true) {
            $licenceRequest->isFirstLicence() => 'no',
            $licenceRequest->is_first_licence === false || filled($licenceRequest->previous_licence_number) => 'yes',
            default => '',
        };
        $this->provider = $licenceRequest->provider->value ?? '';
        $this->licenceType = $licenceRequest->licence_type ?? '';
        $this->driverOnly = $licenceRequest->licence_type !== null && ! $licenceRequest->includes_competitor;
        $this->previousLicenceNumber = $licenceRequest->previous_licence_number ?? '';
        $this->holder = $licenceRequest->holder?->toArray() ?? $this->blankPerson();
        $this->parents = array_map(fn (HolderData $parent): array => $parent->toArray(), $licenceRequest->parentHolders());

        $this->suggestLicenceType();

        $this->openSection = $opensFirst ? $this->nextSection() : '';
    }

    public function open(string $section): void
    {
        $this->openSection = $section;
    }

    /**
     * Another provider has other Licence Types.
     */
    public function updatedProvider(): void
    {
        $this->licenceType = '';
        $this->driverOnly = false;

        $this->suggestLicenceType();
    }

    public function updatedHadLicence(): void
    {
        $this->suggestLicenceType();
    }

    /**
     * Save the licence requested: whether it is the first, provider, Licence Type, competitor licence and, for a renewal,
     * last year's number.
     */
    public function saveLicence(): void
    {
        $this->authorize('update', $this->licenceRequest);

        $this->validate([
            'hadLicence' => ['required', Rule::in(['yes', 'no'])],
            'provider' => ['required', Rule::enum(LicenceProvider::class)->only(LicenceCatalogue::providers())],
        ], messages: ['hadLicence' => __('Say whether the driver had a licence last year.')], attributes: ['provider' => __('Provider')]);

        $isFirstLicence = $this->hadLicence === 'no';

        $provider = LicenceProvider::from($this->provider);

        $currentLicenceType = $this->licenceRequest->provider === $provider ? $this->licenceRequest->licence_type : null;

        $validated = $this->validate([
            'licenceType' => ['required', 'string', Rule::in(LicenceCatalogue::selectableCodes($provider, $currentLicenceType))],
            'driverOnly' => ['boolean'],
            ...$isFirstLicence ? [] : ['previousLicenceNumber' => ['required', 'string', 'max:250', new LicenseNumberValidationRule]],
        ], attributes: [
            'licenceType' => __('Licence type'),
            'previousLicenceNumber' => __('Last year\'s licence number'),
        ]);

        $licenceType = LicenceCatalogue::find($provider, $validated['licenceType']);

        abort_if($licenceType === null, 404);

        $this->saveSection(LicenceRequestSection::Licence, [
            'provider' => $provider,
            'licence_type' => $licenceType->code,
            'includes_competitor' => ! $validated['driverOnly'] && $licenceType->allowsCompetitor(),
            'is_first_licence' => $isFirstLicence,
            'previous_licence_number' => $isFirstLicence ? null : $validated['previousLicenceNumber'],
        ]);

        $this->previousLicenceNumber = $this->licenceRequest->previous_licence_number ?? '';
    }

    /**
     * Save the holder. The first time it declares that the details and the documents are true, as said next to the
     * button, and hands the request to the organizer.
     */
    public function saveHolder(): void
    {
        $this->authorize('update', $this->licenceRequest);

        $validated = $this->validate(HolderData::validationRules(['holder' => $this->holder]), attributes: $this->holderAttributes('holder'));

        $isFirstTime = $this->licenceRequest->status === LicenceRequestStatus::Draft;

        $this->saveSection(LicenceRequestSection::Holder, ['holder' => HolderData::fromValidated($validated['holder'])]);

        $this->isJustHandedOver = $isFirstTime;

        if (! $this->licenceRequest->isUnderage()) {
            $this->parents = [];
        }
    }

    public function addParent(): void
    {
        if (count($this->parents) < 2) {
            $this->parents[] = $this->blankPerson();
        }
    }

    /**
     * Remove the second parent or guardian. The first one is required, its details can only be changed.
     */
    public function removeParent(int $index): void
    {
        abort_unless($index === 1, 404);

        unset($this->parents[$index]);

        $this->parents = array_values($this->parents);
    }

    public function saveParents(): void
    {
        $this->authorize('update', $this->licenceRequest);

        if ($this->parents === []) {
            $this->addError('parents', __('Add at least one parent or guardian.'));

            return;
        }

        $rules = collect(array_keys($this->parents))
            ->flatMap(fn (int $index): array => [
                ...HolderData::validationRules(['parents' => $this->parents], "parents.{$index}"),
                "parents.{$index}.licence_number" => ['nullable', 'string', 'max:250'],
            ])
            ->all();

        $attributes = collect(array_keys($this->parents))
            ->flatMap(fn (int $index): array => [
                ...$this->holderAttributes("parents.{$index}"),
                "parents.{$index}.licence_number" => __('Licence number'),
            ])
            ->all();

        $validated = $this->validate(['parents' => ['required', 'array', 'min:1', 'max:2'], ...$rules], attributes: $attributes);

        $this->saveSection(LicenceRequestSection::Parents, [
            'parents' => array_map(fn (array $parent): HolderData => HolderData::fromValidated($parent), array_values($validated['parents'])),
        ]);
    }

    /**
     * Store a document or signed form as soon as its file is picked. The organizer sees it straight away.
     */
    public function updatedFiles(mixed $file, string $key): void
    {
        $this->authorize('update', $this->licenceRequest);

        $required = $this->findRequiredDocument($key);

        abort_if($required === null, 404);

        if (! $file instanceof UploadedFile) {
            return;
        }

        try {
            app(StoreLicenceRequestUpload::class)($this->licenceRequest, $required, $file);
        } catch (ValidationException $exception) {
            $this->addError("files.{$key}", $exception->validator->errors()->first());

            return;
        }

        unset($this->files[$key]);

        $this->licenceRequest->refresh();
        $this->tellWhatIsLeft();
    }

    /**
     * Move on from a section without fields: documents or forms.
     */
    public function continue(string $section): void
    {
        $section = LicenceRequestSection::from($section);

        abort_unless(in_array($section, [LicenceRequestSection::Documents, LicenceRequestSection::Forms], true), 404);

        $this->authorize('update', $this->licenceRequest);

        $this->openSection = $this->nextSection($section);
    }

    public function render(): View
    {
        $licenceRequest = $this->licenceRequest->load(['documents', 'changeRequests']);

        $provider = LicenceProvider::tryFrom($this->provider);

        $licenceTypes = $provider === null
            ? collect()
            : LicenceCatalogue::selectableTypes($provider, $licenceRequest->provider === $provider ? $licenceRequest->licence_type : null);

        return view('livewire.licence-request-form', [
            'sections' => $licenceRequest->sections(),
            'canEdit' => auth()->user()?->can('update', $licenceRequest) === true,
            'providers' => LicenceCatalogue::providers(),
            'licenceTypes' => $licenceTypes,
            'suggestedLicenceTypes' => $this->hadLicence === 'no' ? $licenceTypes->filter(fn (LicenceTypeData $type): bool => $type->isNational())->values() : collect(),
            'selectedLicenceType' => $licenceTypes->firstWhere('code', $this->licenceType),
            'documents' => $licenceRequest->requiredDocuments(LicenceDocumentKind::Upload),
            'forms' => $licenceRequest->requiredDocuments(LicenceDocumentKind::SignedForm),
            'renewalPrice' => LicenceCatalogue::renewalPriceLabel(),
        ]);
    }

    /**
     * The one-line summary shown on a closed section.
     */
    public function sectionSummary(LicenceRequestSection $section): string
    {
        $licenceRequest = $this->licenceRequest;

        return match ($section) {
            LicenceRequestSection::Licence => collect([
                $licenceRequest->provider?->label(),
                $licenceRequest->licenceTypeLabel(),
                $licenceRequest->isFirstLicence() ? (string) __('First licence') : $licenceRequest->previous_licence_number,
            ])->filter()->join(' · '),
            LicenceRequestSection::Holder => $licenceRequest->holder?->fullName() ?? '',
            LicenceRequestSection::Parents => collect($licenceRequest->parentHolders())->map->fullName()->join(', '),
            LicenceRequestSection::Documents => $this->uploadedCount(LicenceDocumentKind::Upload),
            LicenceRequestSection::Forms => $this->uploadedCount(LicenceDocumentKind::SignedForm),
        };
    }

    /**
     * An empty person whose address already has its keys. An empty array reaches the browser as a JSON array,
     * where the address fields set by wire:model are dropped when sent back, so the first save failed validation.
     *
     * @return array{residence_address: array{address: string, city: string, province: string, postal_code: string}}
     */
    private function blankPerson(): array
    {
        return [
            'residence_address' => [
                'address' => '',
                'city' => '',
                'province' => '',
                'postal_code' => '',
            ],
        ];
    }

    /**
     * Pick the national Licence Type for a first licence when the provider has only one.
     */
    private function suggestLicenceType(): void
    {
        $provider = LicenceProvider::tryFrom($this->provider);

        if ($this->hadLicence !== 'no' || $this->licenceType !== '' || $provider === null) {
            return;
        }

        $national = LicenceCatalogue::types($provider)->filter(fn (LicenceTypeData $type): bool => $type->isNational());

        if ($national->count() === 1) {
            $this->licenceType = $national->sole()->code;
        }
    }

    private function uploadedCount(LicenceDocumentKind $kind): string
    {
        $required = $this->licenceRequest->requiredDocuments($kind);

        return __(':uploaded of :total uploaded', [
            'uploaded' => $required->filter(fn (RequiredDocument $document): bool => $this->licenceRequest->uploadFor($document) !== null)->count(),
            'total' => $required->count(),
        ]);
    }

    private function findRequiredDocument(string $key): ?RequiredDocument
    {
        return $this->licenceRequest->allRequiredDocuments()
            ->first(fn (RequiredDocument $required): bool => $required->key() === $key);
    }

    /**
     * Save the section, then open the next one waiting for the driver.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function saveSection(LicenceRequestSection $section, array $attributes): void
    {
        app(SaveLicenceRequestDetails::class)($this->licenceRequest, $section, $attributes);

        $this->licenceRequest->refresh();

        $this->isJustHandedOver = false;
        $this->openSection = $this->nextSection($section);
        $this->tellWhatIsLeft();
    }

    /**
     * Update the heading of the page, outside this component: how many things are left, and the driver's name.
     */
    private function tellWhatIsLeft(): void
    {
        $count = $this->enrollment === null
            ? $this->licenceRequest->sectionsForDriver()
            : EnrollmentProgress::of($this->enrollment->fresh() ?? $this->enrollment, $this->enrollment->user)->todoCount();

        $this->dispatch('checklist-updated', left: EnrollmentProgress::leftLabel($count), driver: $this->licenceRequest->displayName());
    }

    /**
     * The first section after the given one waiting for the driver, or the first of all: empty when none does.
     */
    private function nextSection(?LicenceRequestSection $after = null): string
    {
        $sections = $this->licenceRequest->sections();

        $start = $after === null ? 0 : (int) array_search($after, $sections, true) + 1;

        $waiting = array_values(array_filter(
            [...array_slice($sections, $start), ...array_slice($sections, 0, $start)],
            fn (LicenceRequestSection $section): bool => $section !== $after && $this->licenceRequest->sectionState($section)->isForDriver(),
        ));

        return ($waiting[0] ?? null)->value ?? '';
    }

    /**
     * Readable names for the holder fields in validation messages.
     *
     * @return array<string, string>
     */
    private function holderAttributes(string $prefix): array
    {
        return [
            "{$prefix}.first_name" => __('First name'),
            "{$prefix}.last_name" => __('Last name'),
            "{$prefix}.sex" => __('Sex'),
            "{$prefix}.birth_date" => __('Birth date'),
            "{$prefix}.birth_place" => __('Birth place'),
            "{$prefix}.fiscal_code" => __('Fiscal code'),
            "{$prefix}.nationality" => __('Nationality'),
            "{$prefix}.email" => __('E-Mail'),
            "{$prefix}.phone" => __('Phone number'),
            "{$prefix}.residence_address.address" => __('Residence address'),
            "{$prefix}.residence_address.city" => __('City'),
            "{$prefix}.residence_address.province" => __('Province'),
            "{$prefix}.residence_address.postal_code" => __('Postal code'),
        ];
    }
}
