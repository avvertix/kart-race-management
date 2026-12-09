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
        'medical_certificate' => 'Competitive sport medical certificate, valid for the whole licence year.',
        'privacy' => 'Signed by both parents when the holder is underage.',
    ],

    'source' => [
        'emitted' => 'Emitted',
        'declared' => 'Declared',
        'participation' => 'From a race',
    ],

    'request_status' => [
        'draft' => 'Draft',
        'submitted' => 'Submitted',
        'in_review' => 'In review',
        'changes_requested' => 'Changes requested',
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
        'ready' => [
            'label' => 'Ready to confirm',
            'description' => 'Everything is in order. Open each one to confirm it.',
        ],
        'payment-proof' => [
            'label' => 'Payment proofs',
            'description' => 'Compare the uploaded proof with the bank account.',
        ],
        'licence-to-verify' => [
            'label' => 'Licences to verify',
            'description' => 'Declared by the driver, not checked yet.',
        ],
        'licence-request' => [
            'label' => 'Licence requests',
            'description' => 'The enrollment moves on when the licence is emitted.',
        ],
        'payment' => [
            'label' => 'Driver payments',
            'description' => 'Not paid yet, or not in full.',
        ],
        'competitor' => [
            'label' => 'Missing competitor',
            'description' => 'Underage drivers without a competitor.',
        ],
        'overdue' => [
            'label' => 'Overdue balances',
            'description' => 'Past the due date. You decide whether to keep them.',
        ],
        'licence-not-valid' => [
            'label' => 'Licences not valid',
            'description' => 'Not a driver licence, or not valid in the championship year.',
        ],
    ],

    'bib_reservation_status' => [
        'pending' => 'Pending',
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
        'pending' => 'To review',
        'accepted' => 'Viewed',
        'flagged' => 'Needs changes',
    ],

];
