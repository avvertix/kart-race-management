<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;

class PaymentSettingsData extends Data
{
    public function __construct(
        public ?string $bank_account = null,
        public ?string $bank_name = null,
        public ?string $bank_holder = null,
    ) {}

    /**
     * These bank details, with the organizer's from the global configuration in place of the empty ones.
     */
    public function withOrganizerFallback(): self
    {
        return new self(
            bank_account: $this->bank_account ?: config('races.organizer.bank_account'),
            bank_name: $this->bank_name ?: config('races.organizer.bank'),
            bank_holder: $this->bank_holder ?: config('races.organizer.bank_holder'),
        );
    }
}
