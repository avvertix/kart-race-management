<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\LicenceRequestTurn;
use App\Models\LicenceRequest;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Licence Requests in progress by who they wait for: the organizer, or their requester.
 */
class LicenceRequestQueue
{
    /**
     * @param  array<string, array<int, int>>  $idsByTurn
     */
    private function __construct(private readonly array $idsByTurn) {}

    /**
     * The requests in progress, all or only for first licences. What is missing depends on the holder, which is
     * encrypted, so whose turn it is is found in PHP.
     */
    public static function load(bool $onlyFirstLicences = false): self
    {
        $idsByTurn = [];

        LicenceRequest::query()
            ->toProcess()
            ->when($onlyFirstLicences, fn (Builder $query) => $query->where('is_first_licence', true))
            ->with(['documents', 'changeRequests', 'coveringEnrollment.payments'])
            ->get()
            ->each(function (LicenceRequest $licenceRequest) use (&$idsByTurn): void {
                $idsByTurn[$licenceRequest->turn()->value][] = $licenceRequest->getKey();
            });

        return new self($idsByTurn);
    }

    /**
     * @return array<int, int>
     */
    public function ids(LicenceRequestTurn $turn): array
    {
        return $this->idsByTurn[$turn->value] ?? [];
    }

    public function count(LicenceRequestTurn $turn): int
    {
        return count($this->ids($turn));
    }
}
