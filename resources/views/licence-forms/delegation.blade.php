{{--
    The delegation to handle the licence paperwork at the ACI sports office, in Italian as the paperwork it replaces.
    Signed by the holder, or by the first parent entered when the holder is underage. What is missing is left blank to fill
    in by hand, as are the date and the signature. The delegate is LICENCE_DELEGATE, blank when not set.
--}}
@php
    /** @var ?\App\Data\HolderData $holder */
    /** @var array<int, \App\Data\HolderData> $parents */
    $date = fn (?string $value) => $value ? \Carbon\CarbonImmutable::parse($value)->format('d/m/Y') : null;
    $isUnderage = $licenceRequest->isUnderage();
    $signer = $isUnderage ? ($parents[0] ?? null) : $holder;
    $previousNumber = $licenceRequest->previous_licence_number;
    $isMechanic = $licenceRequest->licenceTypeData()?->role === \App\Enums\LicenceRole::Mechanic;
    $licence = $isMechanic ? 'Meccanico' : $licenceRequest->licenceTypeData()?->name;
    $licence .= $licence && $licenceRequest->includes_competitor ? ' con licenza concorrente' : '';
    $licence .= $licence && $licenceRequest->validity_year ? ", anno {$licenceRequest->validity_year}" : '';
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>{{ $document->label() }}</title>
    <style>
        @page { margin: 18mm 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.5; }
        .logo { text-align: center; margin-bottom: 14px; }
        .logo img { width: 42mm; }
        h1 { text-align: center; font-size: 16px; margin: 0 0 18px; }
        .recipient { font-weight: bold; margin-bottom: 14px; }
        h2 { text-align: center; font-size: 12px; margin: 20px 0 6px; }
        p { margin: 8px 0; }
        table.line { width: 100%; border-collapse: collapse; margin: 6px 0; }
        table.line td { padding: 6px 8px 1px; width: 1%; white-space: nowrap; vertical-align: bottom; }
        table.line td:first-child { padding-left: 0; }
        table.line td:last-child { padding-right: 0; }
        table.line td.fill { border-bottom: 1px solid #000; width: auto; white-space: normal; padding: 6px 4px 1px; }
        ul { margin: 4px 0; padding-left: 16px; }
        .signature { margin-top: 48px; }
    </style>
</head>
<body>
    <div class="logo">
        <img src="data:image/png;base64,{{ base64_encode((string) file_get_contents(public_path('images/logo-aci-delegation.png'))) }}" alt="ACI Sport">
    </div>

    <h1>DELEGA</h1>

    <p class="recipient">All’Ufficio Sportivo ACI</p>

    <table class="line"><tr>
        <td>Il/La sottoscritto/a</td>
        <td class="fill">{{ $signer?->fullName() }}</td>
    </tr></table>
    <table class="line"><tr>
        <td>nato/a a</td>
        <td class="fill" style="width: 60%">{{ $signer?->birth_place }}</td>
        <td>il</td>
        <td class="fill" style="width: 25%">{{ $date($signer?->birth_date) }}</td>
    </tr></table>
    <table class="line"><tr>
        <td>residente in</td>
        <td class="fill">{{ $signer?->residence_address }}</td>
    </tr></table>
    <table class="line"><tr>
        <td>codice fiscale</td>
        <td class="fill">{{ $signer?->fiscal_code }}</td>
    </tr></table>

    @if ($isUnderage)
        <table class="line"><tr>
            <td>esercente la potestà genitoriale/tutela sul minore</td>
            <td class="fill">{{ $holder?->fullName() }}</td>
        </tr></table>
        <table class="line"><tr>
            <td>nato/a a</td>
            <td class="fill" style="width: 60%">{{ $holder?->birth_place }}</td>
            <td>il</td>
            <td class="fill" style="width: 25%">{{ $date($holder?->birth_date) }}</td>
        </tr></table>
    @endif

    @unless ($licenceRequest->isFirstLicence())
        <table class="line"><tr>
            <td>{{ $isUnderage ? 'licenza del minore n.' : 'titolare di licenza n.' }}</td>
            <td class="fill">{{ $previousNumber }}</td>
        </tr></table>
    @endunless
    <table class="line"><tr>
        <td>richiedente la licenza</td>
        <td class="fill">{{ $licence }}</td>
    </tr></table>

    <h2>DELEGA</h2>

    <table class="line"><tr>
        <td>il/la Sig./Sig.ra</td>
        <td class="fill">{{ config('licences.delegate') }}</td>
    </tr></table>
    <p>ad espletare le pratiche per l’ottenimento/rinnovo della licenza richiesta.</p>

    <p>Si allegano:</p>
    <ul>
        <li>fotocopia dei documenti di riconoscimento{{ $isUnderage ? ' del minore e di chi esercita la potestà/tutela' : '' }};</li>
        @unless ($isMechanic)
            <li>certificato medico sportivo;</li>
        @endunless
        @if ($isUnderage)
            <li>autorizzazione per il rilascio della licenza al minore (potestà genitoriale);</li>
        @endif
        <li>altro: ........................................................................</li>
    </ul>

    <div class="signature">
        <table class="line"><tr>
            <td>Data</td>
            <td class="fill" style="width: 25%"></td>
            <td>Firma</td>
            <td class="fill" style="width: 60%"></td>
        </tr></table>
    </div>
</body>
</html>
