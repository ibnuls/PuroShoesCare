@use('App\Support\Puro')
@php
    $invoiceNo = 'INV-' . $order->created_at->timezone(config('puro.timezone'))->format('Ymd') . '-' . str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
    $verified = $order->verifiedPayment?->submission;
    $method = $order->payment_method ?? 'QRIS';
    $paymentLabel = match (true) {
        $verified !== null => 'LUNAS · ' . ($method === 'CASH' ? 'TUNAI' : 'QRIS'),
        $order->status === 'PENDING_PAYMENT' => 'MENUNGGU VERIFIKASI',
        $order->status === 'CANCELLED' => 'DIBATALKAN',
        default => 'BELUM LUNAS · ' . ($method === 'CASH' ? 'TUNAI' : 'QRIS'),
    };
    $promoCode = $order->promotionVersion?->promotion?->code;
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
        .receipt {
            background: #fff;
            margin: 0 auto;
            padding: 14px 12px 18px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
        }
        body[data-paper="80"] .receipt { width: 76mm; }
        body[data-paper="58"] .receipt { width: 54mm; font-size: 11px; padding: 10px 8px 14px; }

        .center { text-align: center; }
        .brand-title {
            font-size: 16px;
            font-weight: 900;
            letter-spacing: .04em;
            margin: 0;
        }
        body[data-paper="58"] .brand-title { font-size: 14px; }
        .sub {
            font-size: 11px;
            margin: 2px 0 0;
        }
        .divider {
            border: 0;
            border-top: 1px dashed #000;
            margin: 9px 0;
        }
        .divider-double {
            border: 0;
            border-top: 2px solid #000;
            margin: 9px 0;
        }
        .meta-row, .sum-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 8px;
            margin: 3px 0;
        }
        .meta-row span:first-child, .sum-row span:first-child {
            flex-shrink: 0;
        }
        .meta-row strong, .sum-row strong {
            text-align: right;
            word-break: break-word;
        }
        .status-box {
            border: 1.5px solid #000;
            padding: 5px 6px;
            text-align: center;
            font-weight: 900;
            margin: 8px 0;
            letter-spacing: .04em;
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
            gap: 8px;
            font-size: 11px;
        }
        .grand-total {
            font-size: 14px;
            font-weight: 900;
            margin-top: 4px;
        }
        body[data-paper="58"] .grand-total { font-size: 12.5px; }
        .footer-note {
            font-size: 10.5px;
            text-align: center;
            margin-top: 10px;
            line-height: 1.4;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
                margin: 0;
            }
            .no-print {
                display: none !important;
            }
            .receipt {
                box-shadow: none;
                margin: 0;
                width: 100% !important;
                padding: 2mm 2mm 4mm !important;
            }
        }
    </style>
    <style id="page-size-style">@page { size: 80mm auto; margin: 0; }</style>
</head>
<body data-paper="80">
    <div class="toolbar no-print">
        <div class="toolbar-group" role="group" aria-label="Ukuran kertas thermal">
            <span>Kertas:</span>
            <button type="button" id="btn-80" class="active" onclick="setPaper('80')">80mm</button>
            <button type="button" id="btn-58" onclick="setPaper('58')">58mm</button>
        </div>
        <div class="toolbar-group">
            <button type="button" class="btn-print" onclick="window.print()">Cetak Printer</button>
            <a href="{{ route('staff.order', $order->id) }}">Kembali</a>
        </div>
    </div>

    <main class="receipt">
        <div class="center">
            <p class="brand-title">PURO SHOES CARE</p>
            <p class="sub"><strong>{{ $order->branch->name }}</strong></p>
            <p class="sub">{{ $order->branch->address }}</p>
        </div>

        <hr class="divider">

        <div class="meta-row"><span>No. Invoice</span><strong>{{ $invoiceNo }}</strong></div>
        <div class="meta-row"><span>Kode Order</span><strong>{{ $order->access_code }}</strong></div>
        <div class="meta-row"><span>Tanggal</span><strong>{{ Puro::date($order->created_at) }}</strong></div>
        <div class="meta-row"><span>Pelanggan</span><strong>{{ $order->customer_name }}</strong></div>
        <div class="meta-row"><span>WhatsApp</span><strong>{{ $order->customer_phone }}</strong></div>
        <div class="meta-row"><span>Layanan Antar</span><strong>{{ Puro::MODES[$order->fulfilment_mode] }}</strong></div>
        <div class="meta-row"><span>Metode Bayar</span><strong>{{ Puro::PAYMENTS[$method] ?? $method }}</strong></div>
        <div class="meta-row"><span>Admin</span><strong>{{ $cashier->full_name }}</strong></div>

        <div class="status-box">{{ $paymentLabel }}</div>

        @if ($verified)
            <div class="meta-row"><span>Waktu Lunas</span><strong>{{ Puro::date($verified->reviewed_at) }}</strong></div>
        @endif

        <hr class="divider">

        @if ($quote->kind === 'LOGISTICS')
            <div class="item-block">
                <div class="item-title">Biaya Penjemputan (Batal Treatment)</div>
                <div class="item-price-line">
                    <span>Logistik kurir</span>
                    <strong>{{ Puro::money($totals['pickup_fee']) }}</strong>
                </div>
            </div>
        @else
            @foreach ($quote->lines as $index => $line)
                <div class="item-block">
                    <div class="item-title">{{ $index + 1 }}. {{ $order->tariff->display_name }}</div>
                    <div class="item-price-line">
                        <span>{{ $line->item?->item_description ?: ('Barang ' . ($index + 1)) }}</span>
                        <strong>{{ Puro::money($line->unit_price) }}</strong>
                    </div>
                    @if ($line->express_fee > 0)
                        <div class="item-price-line">
                            <span>+ Layanan One Day</span>
                            <strong>{{ Puro::money($line->express_fee) }}</strong>
                        </div>
                    @endif
                </div>
            @endforeach
        @endif

        <hr class="divider">

        @if ($quote->kind !== 'LOGISTICS')
            <div class="sum-row"><span>Subtotal ({{ $quote->lines->count() }} item)</span><strong>{{ Puro::money($totals['subtotal']) }}</strong></div>
        @endif
        @if ($totals['pickup_fee'] > 0 && $quote->kind !== 'LOGISTICS')
            <div class="sum-row"><span>Biaya Jemput/Antar</span><strong>{{ Puro::money($totals['pickup_fee']) }}</strong></div>
        @endif
        @if ($totals['discount'] > 0)
            <div class="sum-row"><span>Diskon{{ $promoCode ? ' (' . $promoCode . ')' : '' }}</span><strong>-{{ Puro::money($totals['discount']) }}</strong></div>
        @endif

        <hr class="divider-double">

        <div class="sum-row grand-total">
            <span>TOTAL</span>
            <strong>{{ Puro::money($totals['total']) }}</strong>
        </div>

        <hr class="divider">

        <div class="footer-note">
            Simpan struk &amp; kode pesanan <strong>{{ $order->access_code }}</strong> untuk pengambilan barang dan cek progres perawatan di website PURO.<br>
            Terima kasih telah mempercayakan perawatan barang Anda di PURO.
        </div>
    </main>

    <script>
        function setPaper(width) {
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
