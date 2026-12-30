<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\NotificationType;
use App\Models\Enrollment;
use App\Models\Licence;
use App\Models\LicenceRequest;
use Carbon\CarbonInterface;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * A notification kept in the app, as shown in the inbox. The text is written when shown, in the language in use,
 * from what it is about: the row stores only its identifier.
 */
final readonly class NotificationItem
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $detail,
        public ?string $url,
        public bool $isRead,
        public CarbonInterface $createdAt,
    ) {}

    /**
     * The inbox items of the given notifications, loading what they are about at once.
     *
     * @param  iterable<int, DatabaseNotification>  $notifications
     * @return Collection<int, self>
     */
    public static function forNotifications(iterable $notifications): Collection
    {
        $notifications = collect($notifications);

        $ulidsOf = fn (string $key) => $notifications->pluck("data.{$key}")->filter()->unique()->values()->all();

        $licenceRequests = LicenceRequest::query()->whereIn('ulid', $ulidsOf('licence_request'))->get()->keyBy('ulid');
        $licences = Licence::query()->whereIn('ulid', $ulidsOf('licence'))->get()->keyBy('ulid');
        $enrollments = Enrollment::query()->whereIn('ulid', $ulidsOf('enrollment'))->with(['championship', 'licence', 'licenceRequest'])->get()->keyBy('ulid');

        return $notifications->map(function (DatabaseNotification $notification) use ($licenceRequests, $licences, $enrollments) {
            $type = NotificationType::fromNotificationClass($notification->type);

            /** @var array{licence_request?: string, licence_requests?: array<int, string>, licence?: string, enrollment?: string} $data */
            $data = $notification->data;

            [$detail, $url] = match (true) {
                isset($data['licence_request']) => self::describeLicenceRequest($licenceRequests->get($data['licence_request']), $type),
                isset($data['licence_requests']) => self::describeLicenceRequests($data['licence_requests'], $type),
                isset($data['licence']) => self::describeLicence($licences->get($data['licence'])),
                isset($data['enrollment']) => self::describeEnrollment($enrollments->get($data['enrollment'])),
                default => [null, null],
            };

            return new self(
                id: $notification->getKey(),
                title: $type?->label() ?? __('Notification'),
                detail: $detail,
                url: $url,
                isRead: $notification->read_at !== null,
                createdAt: $notification->created_at,
            );
        });
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function describeLicenceRequest(?LicenceRequest $licenceRequest, ?NotificationType $type): array
    {
        if ($licenceRequest === null) {
            return [null, null];
        }

        $url = match ($type) {
            NotificationType::LicenceRequestSubmitted => route('licence-request-reviews.show', $licenceRequest),
            default => route('licence-requests.show', $licenceRequest),
        };

        return [collect([$licenceRequest->licenceTypeLabel(), $licenceRequest->holder?->fullName()])->filter()->join(' · '), $url];
    }

    /**
     * The requests of a notification about several, an organizer's daily one or a requester's reminder: the only one
     * left, or the list. Nothing when all were deleted since.
     *
     * @param  array<int, string>  $ulids
     * @return array{0: ?string, 1: ?string}
     */
    private static function describeLicenceRequests(array $ulids, ?NotificationType $type): array
    {
        $ulids = LicenceRequest::query()->whereIn('ulid', $ulids)->pluck('ulid')->all();

        if ($ulids === []) {
            return [null, null];
        }

        if ($type === NotificationType::LicenceRequestUnfinished) {
            return [
                trans_choice('{1} 1 licence request to finish|[2,*] :count licence requests to finish', count($ulids)),
                count($ulids) === 1 ? route('licence-requests.show', $ulids[0]) : route('my-licences.index'),
            ];
        }

        return [
            trans_choice('{1} 1 licence request with something new|[2,*] :count licence requests with something new', count($ulids)),
            count($ulids) === 1 ? route('licence-request-reviews.show', $ulids[0]) : route('licence-request-reviews.index'),
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function describeLicence(?Licence $licence): array
    {
        if ($licence === null) {
            return [null, null];
        }

        return [
            collect([$licence->licenceTypeLabel(), $licence->holder->fullName(), (string) $licence->validity_year])->filter()->implode(' · '),
            route('my-licences.show', $licence),
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function describeEnrollment(?Enrollment $enrollment): array
    {
        if ($enrollment === null) {
            return [null, null];
        }

        return [collect([$enrollment->championship->title, $enrollment->holder()?->fullName()])->filter()->join(' · '), route('my-enrollments.show', $enrollment)];
    }
}
