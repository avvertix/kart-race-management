<?php

declare(strict_types=1);

namespace App\Actions\PromoCodes;

use App\Enums\EntitlementMode;
use App\Enums\PromoCodeStatus;
use App\Models\Championship;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class IssuePromoCode
{
    /**
     * How many random codes are tried before giving up, when they are already taken.
     */
    private const ATTEMPTS = 10;

    /**
     * Issue an unclaimed code for the championship, random unless a custom code is given. Codes are unique across the
     * platform, ignoring case.
     *
     * @param  int  $amount  The number of race fees for credits, the cents for a balance
     * @param  ?string  $notes  Why the code is issued, e.g. the award it is a prize of; seen only by organizers
     *
     * @throws ValidationException when the custom code is taken
     */
    public function __invoke(Championship $championship, User $organizer, EntitlementMode $mode, int $amount, ?string $code = null, ?string $notes = null): PromoCode
    {
        $notes = $notes === null ? null : mb_trim($notes);

        $attributes = [
            'championship_id' => $championship->getKey(),
            'mode' => $mode,
            'amount' => $amount,
            'notes' => $notes === '' ? null : $notes,
            'status' => PromoCodeStatus::Unclaimed,
            'created_by' => $organizer->getKey(),
        ];

        if ($code !== null) {
            $code = PromoCode::normalize($code);

            try {
                return PromoCode::create(['code' => $code, ...$attributes]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['code' => __('The code :code is already in use.', ['code' => $code])]);
            }
        }

        return $this->issueRandom($attributes);
    }

    /**
     * Create a code with a random value, trying another one when it is taken.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function issueRandom(array $attributes): PromoCode
    {
        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(fn () => PromoCode::create(['code' => PromoCode::randomCode(), ...$attributes]));
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new RuntimeException('Could not generate a unique promo code.');
    }
}
