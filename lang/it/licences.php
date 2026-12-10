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
        'LOCAL_NATIONAL' => 'Nazionale',
        'LOCAL_INTERNATIONAL' => 'Internazionale',
        'FOREIGN' => 'Estera',
        'EASYRACE' => 'Easyrace',
        'DAILY' => 'Giornaliera',
    ],

    'competitor' => [
        'LOCAL' => 'Nazionale',
        'FOREIGN' => 'Estera',
    ],

    'provider' => [
        'aci' => 'ACI Sport',
        'asi' => 'ASI',
    ],

    'role' => [
        'driver' => 'Conduttore',
        'mechanic' => 'Meccanico',
    ],

    'document' => [
        'identity_document' => 'Documento d\'identità',
        'medical_certificate' => 'Certificato medico',
        'privacy' => 'Informativa privacy',
        'delegation' => 'Delega',
        'parental_authorisation' => 'Autorizzazione dei genitori',
    ],

    'document_description' => [
        'identity_document' => 'Carta d\'identità o passaporto, con il codice fiscale.',
        'medical_certificate' => 'Certificato medico agonistico, valido per tutto l\'anno della licenza.',
        'privacy' => 'Firmata da entrambi i genitori quando il titolare è minorenne.',
    ],

    'source' => [
        'emitted' => 'Emessa',
        'declared' => 'Dichiarata',
        'participation' => 'Da una gara',
    ],

    'request_status' => [
        'draft' => 'Bozza',
        'submitted' => 'Inviata',
        'in_review' => 'In verifica',
        'changes_requested' => 'Modifiche richieste',
        'verified' => 'Verificata',
        'forwarded' => 'Presso l\'ente',
        'sent_to_provider' => 'Inviata all\'ente',
        'emitted' => 'Emessa',
        'rejected' => 'Respinta',
    ],

    'promo_code_status' => [
        'unclaimed' => 'Da riscattare',
        'claimed' => 'Riscattato',
        'revoked' => 'Revocato',
    ],

    'enrollment_status' => [
        'submitted' => 'Inviata',
        'confirmed' => 'Confermata',
        'rejected' => 'Respinta',
        'withdrawn' => 'Ritirata',
    ],

    'enrollment_step' => [
        'ready' => [
            'label' => 'Da confermare',
            'description' => 'È tutto in ordine. Apri ogni iscrizione per confermarla.',
        ],
        'payment-proof' => [
            'label' => 'Ricevute di pagamento',
            'description' => 'Confronta la ricevuta caricata con il conto bancario.',
        ],
        'licence-to-verify' => [
            'label' => 'Licenze da verificare',
            'description' => 'Dichiarate dal pilota, non ancora controllate.',
        ],
        'licence-request' => [
            'label' => 'Richieste di licenza',
            'description' => 'L\'iscrizione prosegue quando la licenza viene emessa.',
        ],
        'payment' => [
            'label' => 'Pagamenti dei piloti',
            'description' => 'Non ancora pagate, o non per intero.',
        ],
        'competitor' => [
            'label' => 'Concorrente mancante',
            'description' => 'Piloti minorenni senza un concorrente.',
        ],
        'overdue' => [
            'label' => 'Saldi scaduti',
            'description' => 'Oltre la scadenza. Decidi tu se mantenerle.',
        ],
        'licence-not-valid' => [
            'label' => 'Licenze non valide',
            'description' => 'Non sono licenze pilota, o non valgono nell\'anno del campionato.',
        ],
    ],

    'bib_reservation_status' => [
        'pending' => 'In attesa',
        'confirmed' => 'Confermata',
        'released' => 'Liberata',
    ],

    'request_section' => [
        'licence' => 'Licenza',
        'holder' => 'Titolare',
        'parents' => 'Genitori o tutori',
        'documents' => 'Documenti',
        'forms' => 'Moduli da firmare',
    ],

    'request_payment_status' => [
        'awaiting_price' => 'In attesa dell\'importo',
        'awaiting_payment' => 'Da pagare',
        'payment_submitted' => 'Ricevuta caricata',
        'paid' => 'Pagata',
        'covered' => 'Inclusa nell\'iscrizione',
    ],

    'payment_status' => [
        'submitted' => 'Da verificare',
        'confirmed' => 'Confermato',
        'rejected' => 'Respinto',
    ],

    'enrollment_payment_status' => [
        'not_due' => 'Nulla da pagare',
        'awaiting_payment' => 'Da pagare',
        'payment_submitted' => 'Ricevuta caricata',
        'deposit_paid' => 'Acconto pagato',
        'paid' => 'Pagata',
    ],

    'request_document_status' => [
        'pending' => 'Da verificare',
        'accepted' => 'Visto',
        'flagged' => 'Da correggere',
    ],

];
