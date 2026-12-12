<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ __('Promo codes') }} - {{ $championship->title }}</title>
    <style>
        @page { margin: 10mm 14mm; }

        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; margin: 0; padding: 0; color: #18181b; }

        .promo-code { width: 100%; border-collapse: collapse; page-break-inside: avoid; border-bottom: 1px dashed #71717a; }
        .promo-code td { padding: 7mm 0; vertical-align: middle; }
        .promo-code .details { padding-right: 8mm; }
        .promo-code .qr-code { width: 46mm; text-align: right; }
        .promo-code .qr-code img { width: 46mm; height: 46mm; }

        .championship { font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; color: #c2410c; margin: 0; }
        .label { font-size: 9px; color: #71717a; margin: 3mm 0 0 0; }
        .code { font-family: DejaVu Sans Mono, monospace; font-size: 24px; font-weight: bold; letter-spacing: 3px; margin: 0.5mm 0 0 0; }
        .benefit { font-size: 13px; font-weight: bold; margin: 0.5mm 0 0 0; }
        .notes { font-size: 10px; margin: 0.5mm 0 0 0; white-space: pre-line; }
        .status { font-size: 10px; font-weight: bold; color: #b91c1c; margin: 3mm 0 0 0; }
        .link { font-size: 8px; color: #52525b; margin: 4mm 0 0 0; word-wrap: break-word; }
    </style>
</head>
<body>

@foreach ($promoCodes as $promoCode)
    <table class="promo-code">
        <tr>
            <td class="details">
                <p class="championship">{{ $championship->title }}</p>

                <p class="label">{{ __('Promo code') }}</p>
                <p class="code">{{ $promoCode->code }}</p>

                <p class="label">{{ __('Gives') }}</p>
                <p class="benefit">{{ $promoCode->benefit() }}</p>

                @if (filled($promoCode->notes))
                    <p class="label">{{ __('Notes') }}</p>
                    <p class="notes">{{ $promoCode->notes }}</p>
                @endif

                @if ($promoCode->status !== \App\Enums\PromoCodeStatus::Unclaimed)
                    <p class="status">{{ $promoCode->status->label() }}</p>
                @endif

                <p class="link">{{ __('Scan the QR code or open :link to claim it.', ['link' => route('public.promo-codes.show', $promoCode)]) }}</p>
            </td>
            <td class="qr-code">
                <img src="data:image/png;base64,{{ base64_encode($promoCode->qrCodePng(512)) }}" alt="">
            </td>
        </tr>
    </table>
@endforeach

</body>
</html>
