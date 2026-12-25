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
        'medical_certificate' => 'Certificato medico agonistico. Se possibile valido per tutto l\'anno della licenza. Deve coprire almeno l\'inizio delle gare.',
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
        'payment-proof' => [
            'label' => 'Pagamenti da verificare',
            'description' => 'Confronta la ricevuta caricata con il conto bancario.',
        ],
        'payment-go-ahead' => [
            'label' => 'Pagamenti in attesa del tuo via libera',
            'description' => 'Prime licenze: contatta il pilota, poi apri il pagamento.',
        ],
        'licence' => [
            'label' => 'Licenze da verificare o emettere',
            'description' => 'Licenze dichiarate dal pilota e richieste di licenza da esaminare o emettere.',
        ],
        'race-number' => [
            'label' => 'Numeri di gara da confermare',
            'description' => 'Scelti dal pilota. Vengono confermati anche insieme all\'iscrizione.',
        ],
        'ready' => [
            'label' => 'Pronte da confermare',
            'description' => 'È tutto in ordine. Apri ogni iscrizione per confermarla.',
        ],
    ],

    'enrollment_payment_filter' => [
        'due' => 'Da pagare',
        'overdue' => 'Scaduto',
    ],

    'request_status_with_subject' => [
        'draft' => 'Richiesta ancora in bozza',
        'submitted' => 'Richiesta da esaminare',
        'in_review' => 'Richiesta in verifica',
        'changes_requested' => 'Modifiche richieste al pilota',
        'verified' => 'Richiesta verificata, licenza da emettere',
        'forwarded' => 'Richiesta inviata al fornitore',
        'emitted' => 'Licenza emessa',
        'rejected' => 'Richiesta respinta',
    ],

    'request_status_short' => [
        'draft' => 'In bozza',
        'submitted' => 'Da esaminare',
        'in_review' => 'In verifica',
        'changes_requested' => 'In attesa del titolare',
        'verified' => 'Da emettere',
        'forwarded' => 'In verifica',
        'emitted' => 'Emessa',
        'rejected' => 'Respinta',
    ],

    'bib_reservation_status' => [
        'pending' => 'Da confermare',
        'confirmed' => 'Confermato',
        'released' => 'Liberato',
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
        'paid' => 'Pagato',
    ],

    'request_document_status' => [
        'pending' => 'Da verificare',
        'accepted' => 'Visto',
        'flagged' => 'Da correggere',
    ],

];
