<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Licence Language Lines
    |--------------------------------------------------------------------------
    |
    |
    */

    'driver' => [
        'LOCAL_NATIONAL' => 'National',
        'LOCAL_INTERNATIONAL' => 'International',
        'FOREIGN' => 'Foreign',
        'EASYRACE' => 'Easyrace',
        'DAILY' => 'Daily',
    ],

    'competitor' => [
        'LOCAL' => 'Nazional',
        'FOREIGN' => 'Foreign',
    ],

    'provider' => [
        'aci' => 'ACI Sport',
        'asi' => 'ASI',
    ],

    'role' => [
        'driver' => 'Driver',
        'mechanic' => 'Mechanic',
    ],

    'document' => [
        'identity_document' => 'Identity document',
        'medical_certificate' => 'Medical certificate',
        'privacy' => 'Privacy policy',
        'delegation' => 'Delegation',
        'parental_authorisation' => 'Parental authorisation',
    ],

    'document_description' => [
        'identity_document' => 'Identity card or passport, with the fiscal code.',
        'medical_certificate' => 'Competitive sport medical certificate. Valid for the whole licence year if possible. It must at least cover the start of the races. Not needed for a mechanic licence.',
        'privacy' => 'Signed by both parents when the holder is underage.',
    ],

    'source' => [
        'emitted' => 'Emitted',
        'declared' => 'Declared',
        'participation' => 'From a race',
    ],

    'request_status' => [
        'draft' => 'To complete',
        'submitted' => 'In progress',
        'to_check' => 'To check',
        'waiting_requester' => 'Waiting for the driver',
        'verified' => 'Verified',
        'forwarded' => 'With the provider',
        'sent_to_provider' => 'Sent to the provider',
        'emitted' => 'Emitted',
        'rejected' => 'Rejected',
    ],

    'promo_code_status' => [
        'unclaimed' => 'Unclaimed',
        'claimed' => 'Claimed',
        'revoked' => 'Revoked',
    ],

    'enrollment_status' => [
        'submitted' => 'Submitted',
        'confirmed' => 'Confirmed',
        'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn',
    ],

    'enrollment_step' => [
        'payment-proof' => [
            'label' => 'Payments to verify',
            'description' => 'Compare the uploaded proof with the bank account.',
        ],
        'payment-go-ahead' => [
            'label' => 'Payments waiting for your go-ahead',
            'description' => 'First licences: get in touch with the driver, then open the payment.',
        ],
        'licence' => [
            'label' => 'Licences to verify or emit',
            'description' => 'Licences declared by the driver, and licence requests to review or emit.',
        ],
        'race-number' => [
            'label' => 'Race numbers to confirm',
            'description' => 'Picked by the driver. They are also confirmed with the enrollment.',
        ],
        'ready' => [
            'label' => 'Ready to confirm',
            'description' => 'Everything is in order. Open each one to confirm it.',
        ],
    ],

    'enrollment_payment_filter' => [
        'due' => 'To pay',
        'overdue' => 'Overdue',
    ],

    'request_status_with_subject' => [
        'draft' => 'Licence request to complete',
        'submitted' => 'Licence request in progress',
        'to_check' => 'Licence request to check',
        'waiting_requester' => 'Licence request waiting for the driver',
        'verified' => 'Request verified, licence to emit',
        'forwarded' => 'Request sent to the provider',
        'emitted' => 'Licence emitted',
        'rejected' => 'Request rejected',
    ],

    'request_status_short' => [
        'draft' => 'Details missing',
        'submitted' => 'In progress',
        'to_check' => 'To check',
        'waiting_requester' => 'Waiting for the driver',
        'verified' => 'Ready to emit',
        'forwarded' => 'Under review',
        'emitted' => 'Emitted',
        'rejected' => 'Rejected',
    ],

    'bib_reservation_status' => [
        'pending' => 'To confirm',
        'confirmed' => 'Confirmed',
        'released' => 'Released',
    ],

    'request_section' => [
        'licence' => 'Licence',
        'holder' => 'Holder',
        'parents' => 'Parents or guardians',
        'documents' => 'Documents',
        'forms' => 'Forms to sign',
    ],

    'checklist_state' => [
        'to_do' => 'To do',
        'being_checked' => 'Being checked',
        'to_fix' => 'To fix',
        'done' => 'Done',
    ],

    'request_turn' => [
        'organizer' => 'To check',
        'requester' => 'Waiting for the driver',
    ],

    'request_payment_status' => [
        'awaiting_price' => 'Waiting for the amount',
        'awaiting_payment' => 'To pay',
        'payment_submitted' => 'Proof uploaded',
        'paid' => 'Paid',
        'covered' => 'Covered by the enrollment',
    ],

    'payment_status' => [
        'submitted' => 'To review',
        'confirmed' => 'Confirmed',
        'rejected' => 'Rejected',
    ],

    'enrollment_payment_status' => [
        'not_due' => 'Nothing to pay',
        'awaiting_payment' => 'To pay',
        'payment_submitted' => 'Proof uploaded',
        'deposit_paid' => 'Deposit paid',
        'paid' => 'Paid',
    ],

    'request_document_status' => [
        'pending' => 'To check',
        'accepted' => 'Viewed',
        'flagged' => 'Needs changes',
    ],

];
