<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Umepata invoice {{ $booking->booking_ref_no }}</title>
    <style>
        body{font-family:Arial,sans-serif;background:#f5f6f4;color:#17211b;margin:0;padding:32px 16px}
        .invoice{max-width:760px;margin:0 auto;background:#fff;padding:36px;border:1px solid #e5e9e5;border-radius:12px}
        .top{display:flex;justify-content:space-between;gap:24px;align-items:flex-start;border-bottom:1px solid #e5e9e5;padding-bottom:24px;margin-bottom:24px}
        .logo{width:190px;max-width:100%;height:auto}.muted{color:#66736a}.grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin:24px 0}
        .label{font-size:12px;color:#66736a;margin-bottom:5px}.value{font-weight:600;overflow-wrap:anywhere}
        table{width:100%;border-collapse:collapse;margin-top:24px}th,td{padding:14px 10px;border-bottom:1px solid #e5e9e5;text-align:left}th:last-child,td:last-child{text-align:right}
        .total{font-size:18px;font-weight:700}.status{display:inline-block;padding:6px 10px;border-radius:20px;background:#e8f5ec;color:#176b36;font-size:12px;font-weight:700}
        .actions{max-width:760px;margin:16px auto;text-align:right}.actions button{background:#083e27;color:#fff;border:0;border-radius:7px;padding:11px 18px;font-size:14px;cursor:pointer}
        @media(max-width:560px){.invoice{padding:22px}.top{display:block}.grid{grid-template-columns:1fr}.actions{text-align:center}}
        @media print{body{background:#fff;padding:0}.invoice{border:0;border-radius:0;padding:0}.actions{display:none}}
    </style>
</head>
<body>
    <main class="invoice">
        <div class="top">
            <div>
                <img class="logo" src="{{ asset('assets/img/umepata-logo.png') }}" alt="Umepata">
                <p class="muted">Accommodation booking invoice</p>
            </div>
            <div>
                <div class="label">Invoice reference</div>
                <div class="value">{{ $booking->booking_ref_no }}</div>
                <div class="label" style="margin-top:12px">Booking date</div>
                <div class="value">{{ $booking->booking_date ?: '—' }}</div>
            </div>
        </div>
        <div class="grid">
            <div><div class="label">Guest</div><div class="value">{{ trim(($booking->first_name ?? '').' '.($booking->last_name ?? '')) ?: 'Guest' }}</div></div>
            <div><div class="label">Accommodation</div><div class="value">{{ $booking->hotel_name ?: 'Accommodation' }}</div></div>
            <div><div class="label">Check-in</div><div class="value">{{ $booking->checkin ?: '—' }}</div></div>
            <div><div class="label">Check-out</div><div class="value">{{ $booking->checkout ?: '—' }}</div></div>
            <div><div class="label">Booking status</div><div class="value">{{ ucfirst($booking->booking_status ?? 'pending') }}</div></div>
            <div><div class="label">Payment status</div><div class="value"><span class="status">{{ strtoupper($booking->payment_status ?? 'unknown') }}</span></div></div>
        </div>
        <table>
            <thead><tr><th>Description</th><th>Amount</th></tr></thead>
            <tbody>
                <tr><td>Accommodation reservation — {{ $booking->booking_ref_no }}</td><td>{{ $booking->currency_markup ?? $booking->currency_original ?? '' }} {{ $booking->price_markup ?? '—' }}</td></tr>
            </tbody>
            <tfoot><tr><th>Total</th><th class="total">{{ $booking->currency_markup ?? $booking->currency_original ?? '' }} {{ $booking->price_markup ?? '—' }}</th></tr></tfoot>
        </table>
        <p class="muted" style="font-size:12px;margin-top:28px">This invoice reflects the booking amount recorded by Umepata. Payment status is displayed separately above.</p>
    </main>
    <div class="actions"><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
</body>
</html>
