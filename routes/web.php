<?php

declare(strict_types=1);

use App\Features\LicencesAndEnrollments;
use App\Http\Controllers\AwardPrizeCodeController;
use App\Http\Controllers\BibReservationController;
use App\Http\Controllers\BibReservationImportController;
use App\Http\Controllers\BibReservationStatusController;
use App\Http\Controllers\ChampionshipAwardController;
use App\Http\Controllers\ChampionshipBannerController;
use App\Http\Controllers\ChampionshipBonusController;
use App\Http\Controllers\ChampionshipBonusImportController;
use App\Http\Controllers\ChampionshipCategoryController;
use App\Http\Controllers\ChampionshipController;
use App\Http\Controllers\ChampionshipDuplicateDriverController;
use App\Http\Controllers\ChampionshipEnrollmentController;
use App\Http\Controllers\ChampionshipEnrollmentOptionController;
use App\Http\Controllers\ChampionshipParticipantController;
use App\Http\Controllers\ChampionshipPenaltyController;
use App\Http\Controllers\ChampionshipPenaltyImportController;
use App\Http\Controllers\ChampionshipPointSchemeController;
use App\Http\Controllers\ChampionshipPromoCodeController;
use App\Http\Controllers\ChampionshipSettingsController;
use App\Http\Controllers\ChampionshipTireController;
use App\Http\Controllers\CommunicationMessageController;
use App\Http\Controllers\ConfigureRacePenaltySheetController;
use App\Http\Controllers\ConfirmParticipantController;
use App\Http\Controllers\ConfirmParticipantPaymentController;
use App\Http\Controllers\CopyChampionshipBibReservationsController;
use App\Http\Controllers\CopyChampionshipCategoriesController;
use App\Http\Controllers\CopyChampionshipTiresController;
use App\Http\Controllers\EnrollmentReviewController;
use App\Http\Controllers\ExportChampionshipParticipantsController;
use App\Http\Controllers\ExportRaceHeatGridController;
use App\Http\Controllers\ExportRaceParticipantsController;
use App\Http\Controllers\ExportRaceParticipantsForSigningController;
use App\Http\Controllers\ExportRaceParticipantsForTimingController;
use App\Http\Controllers\ExportRacePrefinaleGridController;
use App\Http\Controllers\ExportRaceVerifiedDriversController;
use App\Http\Controllers\LicenceController;
use App\Http\Controllers\LicenceRequestController;
use App\Http\Controllers\LicenceRequestReviewController;
use App\Http\Controllers\LicenceTransferController;
use App\Http\Controllers\ListRacesWithOpenRegistrationController;
use App\Http\Controllers\MyEnrollmentController;
use App\Http\Controllers\MyLicenceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrbitsBackupController;
use App\Http\Controllers\ParticipantFederationAuthorizationController;
use App\Http\Controllers\ParticipantPaymentController;
use App\Http\Controllers\ParticipantSignatureNotificationController;
use App\Http\Controllers\ParticipantTiresController;
use App\Http\Controllers\ParticipantTireVerificationController;
use App\Http\Controllers\ParticipantTransponderController;
use App\Http\Controllers\PrintChampionshipPromoCodesController;
use App\Http\Controllers\PrintRaceParticipantReceiptsController;
use App\Http\Controllers\PrintRaceParticipantsController;
use App\Http\Controllers\PrintRacePenaltySheetController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\PromoCodeClaimController;
use App\Http\Controllers\PromoteHeatResultController;
use App\Http\Controllers\PublicChampionshipAwardController;
use App\Http\Controllers\PublicChampionshipEnrollmentController;
use App\Http\Controllers\PublicLicenceRenewalController;
use App\Http\Controllers\PublicPromoCodeController;
use App\Http\Controllers\PublicRaceResultController;
use App\Http\Controllers\RaceCombinedResultController;
use App\Http\Controllers\RaceCommunicationImportController;
use App\Http\Controllers\RaceCommunicationsController;
use App\Http\Controllers\RaceController;
use App\Http\Controllers\RaceHeatGridController;
use App\Http\Controllers\RaceImportController;
use App\Http\Controllers\RaceInChampionshipController;
use App\Http\Controllers\RaceParticipantController;
use App\Http\Controllers\RacePaymentsController;
use App\Http\Controllers\RaceRegistrationController;
use App\Http\Controllers\RaceTiresController;
use App\Http\Controllers\RaceTranspondersController;
use App\Http\Controllers\RaceTranspondersImportController;
use App\Http\Controllers\RecalculateRaceWildcardsController;
use App\Http\Controllers\ResultRaceController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\SwitchLanguageController;
use App\Http\Controllers\UpdateChampionshipBibSettingsController;
use App\Http\Controllers\UpdateChampionshipBonusSettingsController;
use App\Http\Controllers\UpdateChampionshipEnrollmentSettingsController;
use App\Http\Controllers\UpdateChampionshipEntitlementSettingsController;
use App\Http\Controllers\UpdateChampionshipLicenceSettingsController;
use App\Http\Controllers\UpdateChampionshipPaymentSettingsController;
use App\Http\Controllers\UpdateChampionshipRegistrationFormController;
use App\Http\Controllers\UpdateRaceScoringController;
use App\Http\Controllers\UserController;
use App\Livewire\LicenceRequestForm;
use App\Livewire\LicenceRequestReview;
use App\Livewire\LinkedDrivers;
use Avvertix\AgentRequest\LaravelAgentRequest\Http\Middleware\DenyAgentMiddleware;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;

Route::get('/', ListRacesWithOpenRegistrationController::class)->name('welcome');

Route::view('login/code', 'livewire.auth.login-code')->middleware('guest')->name('login.code');

Route::middleware([
    'auth',
    'auth.session',
    'verified',
    DenyAgentMiddleware::class,
])->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');

    Route::livewire('drivers', LinkedDrivers::class)->name('drivers.index');
});

// Championships and Races management

Route::middleware([
    'auth',
    'auth.session',
    'verified',
    DenyAgentMiddleware::class,
])
    ->prefix('m')
    ->group(function () {

        Route::resource('championships', ChampionshipController::class);

        Route::get('statistics', [StatisticsController::class, 'index'])->name('statistics.index');

        Route::resource('races', RaceController::class)->only(['show', 'edit', 'update', 'destroy']);

        Route::put('races/{race}/scoring', UpdateRaceScoringController::class)->name('races.scoring.update');
        Route::post('races/{race}/wildcards/recalculate', RecalculateRaceWildcardsController::class)->name('races.wildcards.recalculate');

        Route::get('championships/{championship}/races/import', [RaceImportController::class, 'create'])->name('championships.races.import.create');

        Route::post('championships/{championship}/races/import', [RaceImportController::class, 'store'])->name('championships.races.import.store');

        Route::get('championships/{championship}/banner', [ChampionshipBannerController::class, 'index'])
            ->middleware('cache.headers:public;max_age=3600')
            ->name('championships.banner.index');

        Route::get('championships/{championship}/registration-settings', [ChampionshipSettingsController::class, 'registration'])->name('championships.registration-settings.edit');
        Route::get('championships/{championship}/payment-settings', [ChampionshipSettingsController::class, 'payments'])->name('championships.payment-settings.edit');

        Route::put('championships/{championship}/payment', UpdateChampionshipPaymentSettingsController::class)->name('championships.payment.update');

        Route::get('championships/{championship}/bonus-settings', [UpdateChampionshipBonusSettingsController::class, 'edit'])->name('championships.bonus-settings.edit');
        Route::put('championships/{championship}/bonus-settings', [UpdateChampionshipBonusSettingsController::class, 'update'])->name('championships.bonus-settings.update');

        Route::get('championships/{championship}/licence-settings', [UpdateChampionshipLicenceSettingsController::class, 'edit'])->name('championships.licence-settings.edit');
        Route::put('championships/{championship}/licence-settings', [UpdateChampionshipLicenceSettingsController::class, 'update'])->name('championships.licence-settings.update');

        Route::put('championships/{championship}/registration-form', UpdateChampionshipRegistrationFormController::class)->name('championships.registration-form.update');

        Route::put('championships/{championship}/bib-settings', UpdateChampionshipBibSettingsController::class)->name('championships.bib-settings.update');

        Route::post('championships/{championship}/banner', [ChampionshipBannerController::class, 'store'])->name('championships.banner.store');

        Route::delete('championships/{championship}/banner', [ChampionshipBannerController::class, 'destroy'])->name('championships.banner.destroy');

        Route::resource('championships.races', RaceInChampionshipController::class)->shallow()->only(['create', 'store']);

        Route::resource('championships.participants', ChampionshipParticipantController::class)->shallow()->only(['index']);

        Route::get('championships/{championship}/export-participants', ExportChampionshipParticipantsController::class)->name('championships.export.participants');

        Route::get('championships/{championship}/duplicate-drivers', [ChampionshipDuplicateDriverController::class, 'index'])->name('championships.duplicate-drivers.index');
        Route::post('championships/{championship}/duplicate-drivers', [ChampionshipDuplicateDriverController::class, 'store'])->name('championships.duplicate-drivers.store');

        Route::resource('championships.bonuses', ChampionshipBonusController::class)->shallow()->except(['destroy']);

        Route::get('championships/{championship}/bonuses/import', [ChampionshipBonusImportController::class, 'create'])->name('championships.bonuses.import.create');
        Route::post('championships/{championship}/bonuses/import', [ChampionshipBonusImportController::class, 'store'])->name('championships.bonuses.import.store');

        Route::get('championships/{championship}/categories/copy', [CopyChampionshipCategoriesController::class, 'create'])->name('championships.categories.copy');
        Route::post('championships/{championship}/categories/copy', [CopyChampionshipCategoriesController::class, 'store'])->name('championships.categories.store-copy');
        Route::resource('championships.categories', ChampionshipCategoryController::class)->shallow()->except(['destroy']);

        Route::get('championships/{championship}/tire-options/copy', [CopyChampionshipTiresController::class, 'create'])->name('championships.tire-options.copy');
        Route::post('championships/{championship}/tire-options/copy', [CopyChampionshipTiresController::class, 'store'])->name('championships.tire-options.store-copy');
        Route::resource('championships.tire-options', ChampionshipTireController::class)->shallow()->except(['destroy']);

        Route::resource('championships.point-schemes', ChampionshipPointSchemeController::class)->shallow()->except(['destroy', 'show']);

        Route::resource('championships.awards', ChampionshipAwardController::class)->shallow();

        Route::post('awards/{award}/toggle-publish', [ChampionshipAwardController::class, 'togglePublish'])->name('awards.toggle-publish');

        Route::get('awards/{award}/participants/{participant}/breakdown', [ChampionshipAwardController::class, 'breakdown'])->name('awards.participants.breakdown');

        Route::resource('championships.bib-reservations', BibReservationController::class)->shallow();

        Route::get('championships/{championship}/bib-reservations/import', [BibReservationImportController::class, 'create'])->name('championships.bib-reservations.import.create');
        Route::post('championships/{championship}/bib-reservations/import', [BibReservationImportController::class, 'store'])->name('championships.bib-reservations.import.store');

        Route::get('championships/{championship}/bib-reservations/copy', [CopyChampionshipBibReservationsController::class, 'create'])->name('championships.bib-reservations.copy');
        Route::post('championships/{championship}/bib-reservations/copy', [CopyChampionshipBibReservationsController::class, 'store'])->name('championships.bib-reservations.store-copy');

        Route::resource('races.results', ResultRaceController::class)->shallow()->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);

        Route::get('races/{race}/heat-grids/export', ExportRacePrefinaleGridController::class)->name('races.export.prefinale-grid');

        Route::get('races/{race}/heat-grids/export/heats/{heat}', ExportRaceHeatGridController::class)->whereNumber('heat')->name('races.export.heat-grid');

        Route::post('races/{race}/results/combine-qualifying', [RaceCombinedResultController::class, 'qualifying'])->name('races.results.combine-qualifying');

        Route::post('races/{race}/results/combine-heats', [RaceCombinedResultController::class, 'heats'])->name('races.results.combine-heats');

        Route::get('races/{race}/heat-grids', [RaceHeatGridController::class, 'index'])->name('races.heat-grids.index');

        Route::post('results/{result}/promotion', [PromoteHeatResultController::class, 'store'])->name('results.promotion.store');

        Route::delete('results/{result}/promotion', [PromoteHeatResultController::class, 'destroy'])->name('results.promotion.destroy');

        Route::post('results/{result}/toggle-publish', [ResultRaceController::class, 'togglePublish'])->name('results.toggle-publish');

        Route::post('results/{result}/link-participants', [ResultRaceController::class, 'linkParticipants'])->name('results.link-participants');

        Route::post('races/{race}/results/link-participants', [ResultRaceController::class, 'linkAllParticipants'])->name('races.results.link-participants');

        Route::post('races/{race}/results/publish-all', [ResultRaceController::class, 'publishAll'])->name('races.results.publish-all');

        Route::post('results/{result}/assign-points', [ResultRaceController::class, 'assignPoints'])->name('results.assign-points');

        Route::post('races/{race}/results/assign-points', [ResultRaceController::class, 'assignPointsToAll'])->name('races.results.assign-points');

        Route::resource('races.participants', RaceParticipantController::class)->shallow();

        Route::resource('orbits-backups', OrbitsBackupController::class)->except(['create', 'edit', 'update']);

        Route::get('races/{race}/participants/print', PrintRaceParticipantsController::class)->name('races.participants.print');

        Route::get('races/{race}/participant-receipts/print', PrintRaceParticipantReceiptsController::class)->name('races.participant-receipts.print');

        Route::get('races/{race}/penalty-sheet', ConfigureRacePenaltySheetController::class)->name('races.penalty-sheet.configure');

        Route::get('races/{race}/penalty-sheet/print', PrintRacePenaltySheetController::class)->name('races.penalty-sheet.print');

        Route::get('races/{race}/payments', RacePaymentsController::class)->name('races.payments');

        Route::post('participants/{participant}/confirm-payment', ConfirmParticipantPaymentController::class)->name('participants.confirm-payment');

        Route::get('races/{race}/tires', RaceTiresController::class)->name('races.tires');

        Route::resource('participants.tires', ParticipantTiresController::class)->shallow()->only(['index', 'create', 'store', 'edit', 'update']);

        Route::get('races/{race}/transponders', RaceTranspondersController::class)->name('races.transponders');

        Route::get('races/{race}/transponders/import', [RaceTranspondersImportController::class, 'create'])->name('races.transponders.import.create');
        Route::post('races/{race}/transponders/import', [RaceTranspondersImportController::class, 'store'])->name('races.transponders.import.store');

        Route::resource('participants.transponders', ParticipantTransponderController::class)->shallow()->except(['show']);

        Route::get('races/{race}/export-participants', ExportRaceParticipantsController::class)->name('races.export.participants');

        Route::get('races/{race}/export-transponders', ExportRaceParticipantsForTimingController::class)->name('races.export.transponders');

        Route::get('races/{race}/export-verified-drivers', ExportRaceVerifiedDriversController::class)->name('races.export.verified-drivers');

        Route::get('races/{race}/export-signature', ExportRaceParticipantsForSigningController::class)->name('races.export.signature');

        Route::resource('communications', CommunicationMessageController::class)->except(['create', 'show']);

        Route::resource('championships.penalties', ChampionshipPenaltyController::class)->shallow()->except(['show']);

        Route::get('championships/{championship}/penalties/import', [ChampionshipPenaltyImportController::class, 'create'])->name('championships.penalties.import.create');
        Route::post('championships/{championship}/penalties/import', [ChampionshipPenaltyImportController::class, 'store'])->name('championships.penalties.import.store');

        Route::get('races/{race}/communications', RaceCommunicationsController::class)->name('races.communications.index');

        Route::get('races/{race}/communications/import', [RaceCommunicationImportController::class, 'create'])->name('races.communications.import.create');
        Route::post('races/{race}/communications/import', [RaceCommunicationImportController::class, 'store'])->name('races.communications.import.store');

        Route::resource('users', UserController::class)->except(['show']);

        Route::middleware(EnsureFeaturesAreActive::using(LicencesAndEnrollments::class))->group(function () {
            Route::get('championships/{championship}/enrollment-settings', [UpdateChampionshipEnrollmentSettingsController::class, 'edit'])->name('championships.enrollment-settings.edit');
            Route::put('championships/{championship}/enrollment-settings', [UpdateChampionshipEnrollmentSettingsController::class, 'update'])->name('championships.enrollment-settings.update');
            Route::get('championships/{championship}/enrollment-options/create', [ChampionshipEnrollmentOptionController::class, 'create'])->name('championships.enrollment-options.create');
            Route::post('championships/{championship}/enrollment-options', [ChampionshipEnrollmentOptionController::class, 'store'])->name('championships.enrollment-options.store');
            Route::get('enrollment-options/{enrollmentOption}/edit', [ChampionshipEnrollmentOptionController::class, 'edit'])->name('enrollment-options.edit');
            Route::put('enrollment-options/{enrollmentOption}', [ChampionshipEnrollmentOptionController::class, 'update'])->name('enrollment-options.update');
            Route::put('championships/{championship}/entitlement-settings', UpdateChampionshipEntitlementSettingsController::class)->name('championships.entitlement-settings.update');

            Route::get('championships/{championship}/promo-codes', [ChampionshipPromoCodeController::class, 'index'])->name('championships.promo-codes.index');
            Route::get('championships/{championship}/promo-codes/create', [ChampionshipPromoCodeController::class, 'create'])->name('championships.promo-codes.create');
            Route::post('championships/{championship}/promo-codes', [ChampionshipPromoCodeController::class, 'store'])->name('championships.promo-codes.store');
            Route::get('championships/{championship}/promo-codes/print', PrintChampionshipPromoCodesController::class)->name('championships.promo-codes.print');
            Route::scopeBindings()->group(function () {
                Route::get('championships/{championship}/promo-codes/{promoCode}', [ChampionshipPromoCodeController::class, 'show'])->name('championships.promo-codes.show');
                Route::get('championships/{championship}/promo-codes/{promoCode}/qr-code.{format}', [ChampionshipPromoCodeController::class, 'qrCode'])->whereIn('format', ['svg', 'png'])->name('championships.promo-codes.qr-code');
                Route::get('championships/{championship}/promo-codes/{promoCode}/edit', [ChampionshipPromoCodeController::class, 'edit'])->name('championships.promo-codes.edit');
                Route::put('championships/{championship}/promo-codes/{promoCode}', [ChampionshipPromoCodeController::class, 'update'])->name('championships.promo-codes.update');
            });
            Route::delete('promo-codes/{promoCode}', [ChampionshipPromoCodeController::class, 'destroy'])->name('promo-codes.destroy');
            Route::get('awards/{award}/prize-codes', [AwardPrizeCodeController::class, 'create'])->name('awards.prize-codes.create');
            Route::post('awards/{award}/prize-codes', [AwardPrizeCodeController::class, 'store'])->name('awards.prize-codes.store');
            Route::post('promo-codes/{promoCode}/restore', [ChampionshipPromoCodeController::class, 'restore'])->name('promo-codes.restore');

            Route::post('bib-reservations/{bib_reservation}/confirm', [BibReservationStatusController::class, 'confirm'])->name('bib-reservations.confirm');
            Route::post('bib-reservations/{bib_reservation}/release', [BibReservationStatusController::class, 'release'])->name('bib-reservations.release');

            Route::get('championships/{championship}/enrollments', [ChampionshipEnrollmentController::class, 'index'])->name('championships.enrollments.index');
            Route::get('championships/{championship}/enrollments/create', [ChampionshipEnrollmentController::class, 'create'])->name('championships.enrollments.create');
            Route::post('championships/{championship}/enrollments', [ChampionshipEnrollmentController::class, 'store'])->name('championships.enrollments.store');
            Route::get('enrollments', [EnrollmentReviewController::class, 'index'])->name('enrollments.index');
            Route::get('enrollments/{enrollment}', [EnrollmentReviewController::class, 'show'])->name('enrollments.show');
            Route::post('enrollments/{enrollment}/verify-licence', [EnrollmentReviewController::class, 'verifyLicence'])->name('enrollments.verify-licence');
            Route::post('enrollments/{enrollment}/confirm', [EnrollmentReviewController::class, 'confirm'])->name('enrollments.confirm');
            Route::post('enrollments/{enrollment}/reject', [EnrollmentReviewController::class, 'reject'])->name('enrollments.reject');
            Route::post('enrollments/{enrollment}/withdraw', [EnrollmentReviewController::class, 'withdraw'])->name('enrollments.withdraw');
            Route::put('enrollments/{enrollment}/race-number', [EnrollmentReviewController::class, 'raceNumber'])->name('enrollments.race-number.update');
            Route::put('enrollments/{enrollment}/competitor', [EnrollmentReviewController::class, 'competitor'])->name('enrollments.competitor.update');
            Route::put('enrollments/{enrollment}/licence-request', [EnrollmentReviewController::class, 'licenceRequest'])->name('enrollments.licence-request.update');
            Route::post('enrollments/{enrollment}/payment/allow', [EnrollmentReviewController::class, 'allowPayment'])->name('enrollments.payment.allow');
            Route::post('enrollments/{enrollment}/payment/confirm', [EnrollmentReviewController::class, 'confirmPayment'])->name('enrollments.payment.confirm');
            Route::post('enrollments/{enrollment}/payment/reject', [EnrollmentReviewController::class, 'rejectPayment'])->name('enrollments.payment.reject');
            Route::post('enrollments/{enrollment}/payment/record', [EnrollmentReviewController::class, 'recordPayment'])->name('enrollments.payment.record');
            Route::put('enrollments/{enrollment}/option', [EnrollmentReviewController::class, 'option'])->name('enrollments.option.update');
            Route::post('enrollments/{enrollment}/credit', [EnrollmentReviewController::class, 'credit'])->name('enrollments.credit');
            Route::post('enrollments/{enrollment}/bring-back', [EnrollmentReviewController::class, 'bringBack'])->name('enrollments.bring-back');

            Route::resource('licences', LicenceController::class)->only(['index', 'show']);
            Route::post('licences/{licence}/verify', [LicenceController::class, 'verify'])->name('licences.verify');

            Route::get('licence-requests', [LicenceRequestReviewController::class, 'index'])->name('licence-request-reviews.index');
            Route::livewire('licence-requests/{licenceRequest}', LicenceRequestReview::class)->name('licence-request-reviews.show');
        });

    });

// Championship enrollment, promo codes, and the licences and enrollments of the signed-in user, while in early access (see App\Features\LicencesAndEnrollments)

Route::get('championships/{championship}/enrollment', [PublicChampionshipEnrollmentController::class, 'show'])
    ->middleware(EnsureFeaturesAreActive::using(LicencesAndEnrollments::class))
    ->name('public.championships.enrollment');

Route::get('licence-renewal', PublicLicenceRenewalController::class)
    ->middleware(EnsureFeaturesAreActive::using(LicencesAndEnrollments::class))
    ->name('public.licence-renewal');

Route::get('promo-codes/{promoCode}', [PublicPromoCodeController::class, 'show'])
    ->middleware(EnsureFeaturesAreActive::using(LicencesAndEnrollments::class))
    ->name('public.promo-codes.show');

Route::middleware([
    'auth',
    'auth.session',
    'verified',
    DenyAgentMiddleware::class,
    EnsureFeaturesAreActive::using(LicencesAndEnrollments::class),
])->group(function () {
    Route::post('championships/{championship}/enrollment', [PublicChampionshipEnrollmentController::class, 'store'])->name('public.championships.enrollment.store');
    Route::get('my-enrollments/{enrollment}', [MyEnrollmentController::class, 'show'])->name('my-enrollments.show');
    Route::post('my-enrollments/{enrollment}/withdraw', [MyEnrollmentController::class, 'withdraw'])->name('my-enrollments.withdraw');
    Route::put('my-enrollments/{enrollment}/licence', [MyEnrollmentController::class, 'updateLicence'])->name('my-enrollments.licence.update');
    Route::put('my-enrollments/{enrollment}/competitor', [MyEnrollmentController::class, 'updateCompetitor'])->name('my-enrollments.competitor.update');
    Route::put('my-enrollments/{enrollment}/option', [MyEnrollmentController::class, 'updateOption'])->name('my-enrollments.option.update');
    Route::post('my-enrollments/{enrollment}/payment', [MyEnrollmentController::class, 'pay'])
        ->middleware('throttle:10,10')
        ->name('my-enrollments.payment.store');

    Route::post('promo-codes/find', [PromoCodeClaimController::class, 'find'])
        ->middleware('throttle:20,1')
        ->name('promo-codes.find');
    Route::post('promo-codes/{promoCode}/claim', [PromoCodeClaimController::class, 'claim'])
        ->middleware('throttle:10,1')
        ->name('promo-codes.claim');
    Route::get('my-enrollments/{enrollment}/race-number', [MyEnrollmentController::class, 'editRaceNumber'])->name('my-enrollments.race-number.edit');
    Route::put('my-enrollments/{enrollment}/race-number', [MyEnrollmentController::class, 'updateRaceNumber'])
        ->middleware('throttle:30,1')
        ->name('my-enrollments.race-number.update');

    Route::get('licences/from-participation/{participant}', [LicenceTransferController::class, 'create'])->name('my-licences.transfers.create');
    Route::post('licences/from-participation/{participant}', [LicenceTransferController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('my-licences.transfers.store');

    Route::resource('licences', MyLicenceController::class)->names('my-licences');

    Route::post('licence-requests', [LicenceRequestController::class, 'store'])->name('licence-requests.store');
    Route::get('licence-requests/{licenceRequest}', [LicenceRequestController::class, 'show'])->name('licence-requests.show');
    Route::post('licence-requests/{licenceRequest}/payment', [LicenceRequestController::class, 'pay'])
        ->middleware('throttle:10,10')
        ->name('licence-requests.payment.store');
    Route::livewire('licence-requests/{licenceRequest}/edit', LicenceRequestForm::class)->name('licence-requests.edit');
    Route::delete('licence-requests/{licenceRequest}', [LicenceRequestController::class, 'destroy'])->name('licence-requests.destroy');
    Route::get('licence-requests/{licenceRequest}/documents/{document}', [LicenceRequestController::class, 'document'])->name('licence-requests.documents.show');
    Route::get('licence-requests/{licenceRequest}/forms/{document}', [LicenceRequestController::class, 'form'])->name('licence-requests.forms.show');

    Route::get('licences/{licence}/temporary-licence', [MyLicenceController::class, 'temporaryLicence'])
        ->middleware('signed')
        ->name('my-licences.temporary-licence');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');
});

// Public race results

Route::get('races/{race}/results', [PublicRaceResultController::class, 'index'])->name('public.races.results.index');

Route::get('results/{result}/show', [PublicRaceResultController::class, 'show'])->name('public.results.show');

// Public championship awards

Route::get('championships/{championship}/awards', [PublicChampionshipAwardController::class, 'index'])->name('public.championships.awards.index');

Route::get('awards/{award}', [PublicChampionshipAwardController::class, 'show'])->name('public.awards.show');

// Self registration

Route::middleware(DenyAgentMiddleware::class)->resource('races.registration', RaceRegistrationController::class)->only(['show', 'create', 'store'])->shallow();

Route::post('registration-verification', [ParticipantSignatureNotificationController::class, 'store'])
    ->name('registration-verification.send')
    ->middleware(['signed', 'throttle:60,1']);

Route::post('payment-verification', [ParticipantPaymentController::class, 'store'])
    ->name('payment-verification.store')
    ->middleware(['signed', 'throttle:60,1']);

Route::get('payment-verification/{payment}', [ParticipantPaymentController::class, 'show'])
    ->name('payment-verification.show')
    ->middleware(['signed']);

Route::post('federation-authorization', [ParticipantFederationAuthorizationController::class, 'store'])
    ->name('federation-authorization.store')
    ->middleware(['signed', 'throttle:60,1']);

Route::get('federation-authorization/{authorization}', [ParticipantFederationAuthorizationController::class, 'show'])
    ->name('federation-authorization.show')
    ->middleware(['signed']);

// Signature for registration

Route::get('confirm-participation', ConfirmParticipantController::class)
    ->name('participant.sign.create')
    ->middleware('signed');

Route::get('tires-verification/{registration}', [ParticipantTireVerificationController::class, 'show'])
    ->name('tires-verification.show');

// Privacy Policy page

Route::get('/privacy-policy', [PrivacyPolicyController::class, 'show'])->name('policy.show');

Route::get('/swtich-language', SwitchLanguageController::class)->name('language.change');

require __DIR__.'/settings.php';
