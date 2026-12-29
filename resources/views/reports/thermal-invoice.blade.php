@use('App\Support\Puro')
@php
    $invoiceNo = 'INV-' . $order->created_at->timezone(config('puro.timezone'))->format('Ymd') . '-' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
    $verified = $order->verifiedPayment?->submission;
    $method = ($order->payment_method ?? 'QRIS') === 'CASH' ? 'TUNAI' : 'QRIS';
    $paymentLabel = match (true) {
        $verified !== null => 'LUNAS - ' . $method,
        $order->status === 'PENDING_PAYMENT' => 'MENUNGGU VERIFIKASI',
        $order->status === 'CANCELLED' => 'DIBATALKAN',
        default => 'BELUM LUNAS - ' . $method,
    };
    $promoCode = $order->promotionVersion?->promotion?->code;

    $groupedLines = $quote->lines
        ->groupBy(fn ($line) => mb_strtolower(trim($line->item?->item_description ?? '')) . '|' . $line->unit_price . '|' . $line->express_fee)
        ->values();
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoiceNo }} · {{ $order->access_code }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 12px 48px;
            background: #e9ebe6;
            color: #000;
            font-family: "Courier New", Courier, monospace;
            font-size: 12px;
            line-height: 1.45;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            max-width: 420px;
            margin: 0 auto 16px;
            background: #171b19;
            color: #fff;
            padding: 10px 12px;
            border-radius: 10px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-family: system-ui, -apple-system, sans-serif;
            font-size: 12px;
        }
        .toolbar-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .toolbar button, .toolbar a {
            border: 1px solid #3c443e;
            background: #282e2a;
            color: #fff;
            padding: 6px 10px;
            border-radius: 6px;
            font: inherit;
            font-weight: 700;
            font-size: 11px;
            cursor: pointer;
            text-decoration: none;
        }
        .toolbar button.active,
        .toolbar .btn-print {
            background: #e8ff00;
            border-color: #e8ff00;
            color: #111;
        }
        .toolbar .btn-bt {
            background: #fff;
            border-color: #fff;
            color: #111;
        }
        .receipt {
            background: #fff;
            margin: 0 auto;
            padding: 14px 12px 18px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
            font-weight: 700;
        }
        body[data-paper="80"] .receipt { width: 76mm; }
        body[data-paper="58"] .receipt { width: 54mm; font-size: 10.5px; padding: 10px 8px 14px; }

        .center { text-align: center; }
        .brand-title {
            font-size: 15px;
            font-weight: 700;
            letter-spacing: .03em;
            margin: 0;
        }
        body[data-paper="58"] .brand-title { font-size: 13px; }
        .sub {
            font-size: 11px;
            margin: 2px 0 0;
        }
        .divider {
            border: 0;
            border-top: 1px dashed #000;
            margin: 8px 0;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 1.5px 0;
            vertical-align: top;
        }
        .meta-label {
            white-space: nowrap;
            width: 68px;
        }
        body[data-paper="58"] .meta-label { width: 58px; }
        .meta-sep {
            width: 10px;
            text-align: center;
        }
        .meta-val {
            word-break: break-word;
        }
        .status-line {
            text-align: center;
            font-weight: 700;
            letter-spacing: .04em;
            padding: 2px 0;
        }
        .section-label {
            font-weight: 700;
            margin: 4px 0 6px;
        }
        .item-block {
            margin: 6px 0;
        }
        .item-title {
            font-weight: 700;
            word-break: break-word;
        }
        .item-price-line {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 6px;
            padding-left: 10px;
        }
        .item-price-line span:first-child {
            min-width: 0;
            overflow-wrap: anywhere;
        }
        .item-price-line strong {
            white-space: nowrap;
            flex-shrink: 0;
            font-weight: 700;
        }
        .sum-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 6px;
            margin: 2.5px 0;
        }
        .sum-row span:first-child {
            min-width: 0;
            overflow-wrap: anywhere;
        }
        .sum-row span:last-child {
            white-space: nowrap;
            flex-shrink: 0;
        }
        .sum-row.grand-total {
            font-weight: 700;
            font-size: 13px;
            margin-top: 4px;
        }
        body[data-paper="58"] .sum-row.grand-total { font-size: 12px; }
        .footer-note {
            text-align: center;
            margin-top: 10px;
            font-size: 10.5px;
            line-height: 1.45;
        }
        .footer-note p {
            margin: 0 0 8px;
        }
        .footer-note p:last-child {
            margin-bottom: 0;
            font-weight: 700;
        }
        @media print {
            html,
            body {
                background: #fff;
                padding: 0 !important;
                margin: 0 !important;
                width: 100% !important;
            }
            .no-print {
                display: none !important;
            }
            .receipt {
                box-shadow: none;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                padding: 2mm 3mm 4mm 0 !important;
                font-weight: 700 !important;
                -webkit-text-stroke: 0 !important;
            }
            body[data-paper="80"] .receipt {
                font-size: 11.5px !important;
            }
            body[data-paper="58"] .receipt {
                font-size: 10.5px !important;
            }
        }
    </style>
    <style id="page-size-style">@page { size: 58mm auto; margin: 0; }</style>
</head>
<body data-paper="58">
    <div class="toolbar no-print">
        <div class="toolbar-group" role="group" aria-label="Ukuran kertas thermal">
            <span>Kertas:</span>
            <button type="button" id="btn-58" class="active" onclick="setPaper('58')">58mm</button>
            <button type="button" id="btn-80" onclick="setPaper('80')">80mm</button>
        </div>
        <div class="toolbar-group">
            <button type="button" class="btn-print" onclick="window.print()">Cetak Printer</button>
            <a id="btn-bt-print" class="btn-bt" href="my.bluetoothprint.scheme://{{ $btUrls['58'] }}" title="Cetak dari HP Android lewat aplikasi Bluetooth Print">Bluetooth Print (HP)</a>
            <a href="{{ route('staff.order', $order->id) }}">Kembali</a>
        </div>
    </div>

    <main class="receipt">
        <div class="center">
            <p class="brand-title">PURO SHOES CARE</p>
            <p class="sub">{{ $order->branch->area }}</p>
        </div>

        <hr class="divider">

        <table class="meta-table">
            <tr><td class="meta-label">Invoice</td><td class="meta-sep">:</td><td class="meta-val">{{ $invoiceNo }}</td></tr>
            <tr><td class="meta-label">Order</td><td class="meta-sep">:</td><td class="meta-val">{{ $order->access_code }}</td></tr>
            <tr><td class="meta-label">Tanggal</td><td class="meta-sep">:</td><td class="meta-val">{{ Puro::date($order->created_at) }}</td></tr>
            <tr><td class="meta-label">Pelanggan</td><td class="meta-sep">:</td><td class="meta-val">{{ $order->customer_name }}</td></tr>
            <tr><td class="meta-label">WhatsApp</td><td class="meta-sep">:</td><td class="meta-val">{{ $order->customer_phone }}</td></tr>
        </table>

        <hr class="divider">
        <div class="status-line">{{ $paymentLabel }}</div>
        <hr class="divider">

        <div class="section-label">DETAIL PESANAN</div>

        @if ($quote->kind === 'LOGISTICS')
            <div class="item-block">
                <div class="item-title">1. Biaya Penjemputan</div>
                <div class="item-price-line">
                    <span>Logistik kurir</span>
                    <strong>{{ Puro::money($totals['pickup_fee']) }}</strong>
                </div>
            </div>
        @else
            @foreach ($groupedLines as $index => $group)
                @php
                    $first = $group->first();
                    $qty = $group->count();
                    $desc = $first->item?->item_description ?: 'Barang';
                    $linePrice = $first->unit_price * $qty;
                    $expressPrice = $first->express_fee * $qty;
                @endphp
                <div class="item-block">
                    <div class="item-title">{{ $index + 1 }}. {{ $order->tariff->display_name }}</div>
                    <div class="item-price-line">
                        <span>{{ $desc }} ({{ $qty }} pcs)</span>
                        <strong>{{ Puro::money($linePrice) }}</strong>
                    </div>
                    @if ($expressPrice > 0)
                        <div class="item-price-line">
                            <span>+ One Day ({{ $qty }} pcs)</span>
                            <strong>{{ Puro::money($expressPrice) }}</strong>
                        </div>
                    @endif
                </div>
            @endforeach
        @endif

        <hr class="divider">

        <div class="sum-row"><span>Subtotal</span><span>{{ Puro::money($totals['subtotal']) }}</span></div>
        <div class="sum-row"><span>Delivery</span><span>{{ $totals['pickup_fee'] > 0 ? Puro::money($totals['pickup_fee']) : '-' }}</span></div>
        @if ($totals['discount'] > 0)
            <div class="sum-row"><span>Diskon{{ $promoCode ? ' (' . $promoCode . ')' : '' }}</span><span>-{{ Puro::money($totals['discount']) }}</span></div>
        @endif
        <div class="sum-row grand-total"><span>TOTAL</span><span>{{ Puro::money($totals['total']) }}</span></div>

        <hr class="divider">

        <div class="footer-note">
            <p>Terima kasih telah memilih PURO.</p>
            <p>Simpan nota ini untuk pengambilan<br>dan pengecekan progres pesanan.</p>
            <p>Pure Care, Pure Solution.</p>
        </div>
    </main>

    <script>
        var BT_URLS = @js($btUrls);

        function setPaper(width) {
            var btLink = document.getElementById('btn-bt-print');
            if (btLink && BT_URLS[width]) {
                btLink.setAttribute('href', 'my.bluetoothprint.scheme://' + BT_URLS[width]);
            }
            document.body.setAttribute('data-paper', width);
            document.getElementById('btn-80').classList.toggle('active', width === '80');
            document.getElementById('btn-58').classList.toggle('active', width === '58');
            document.getElementById('page-size-style').textContent = '@page { size: ' + width + 'mm auto; margin: 0; }';
            try { localStorage.setItem('puro_thermal_width', width); } catch (e) {}
        }
        (function () {
            try {
                var saved = localStorage.getItem('puro_thermal_width');
                if (saved === '58' || saved === '80') setPaper(saved);
            } catch (e) {}
            if (new URLSearchParams(window.location.search).get('print') === '1') {
                window.addEventListener('load', function () {
                    setTimeout(function () { window.print(); }, 200);
                });
            }
        })();
    </script>
</body>
</html>
