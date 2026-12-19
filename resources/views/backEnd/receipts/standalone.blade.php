<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $invoice }}</title>
    @include('backEnd.receipts.styles')
    @if($pdf ?? false)
        {{-- Keep Dompdf's line boxes close to the browser's compact receipt. --}}
        <style>
            .mi-table td { height: auto; }
            .mi-table td, .mi-table td span { line-height: 9.4px; }
            .mi-dense .mi-table td, .mi-dense .mi-table td span { line-height: 7px; }
            .mi-table th { height: auto; line-height: 7px; }
            .mi-summary td { height: auto; line-height: 9.4px; }
            .mi-summary .mi-total-row td { height: auto; line-height: 11px; }
            .mi-summary .mi-payment td { line-height: 8px; }
            .mi-customer-line { line-height: 8.6px; }
            .mi-address { line-height: 7.6px; }
            .mi-continued { height: auto; line-height: 8px; }
            .mi-footer-text { line-height: 7px; }
            .mi-thanks { line-height: 8px; }
        </style>
    @endif
</head>
<body class="mi-standalone{{ ($pdf ?? false) ? '' : ' mi-print-page' }}">
    @include('backEnd.receipts.document')
    @unless($pdf ?? false)
        <script>window.addEventListener('load', function () { window.print(); });</script>
    @endunless
</body>
</html>
