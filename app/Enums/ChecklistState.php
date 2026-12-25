<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How an item of the driver's checklist stands: a section of a Licence Request, a document, a payment.
 */
enum ChecklistState: string
{
    case ToDo = 'to_do';
    case BeingChecked = 'being_checked';
    case ToFix = 'to_fix';
    case Done = 'done';

    /**
     * Whether the item waits for the driver.
     */
    public function isForDriver(): bool
    {
        return in_array($this, [self::ToDo, self::ToFix], true);
    }

    /**
     * The human readable name of the state.
     */
    public function label(): string
    {
        return trans("licences.checklist_state.{$this->value}");
    }
}
