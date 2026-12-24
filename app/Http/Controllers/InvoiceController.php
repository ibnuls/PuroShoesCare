<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderAccess;
use App\Support\Puro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class InvoiceController extends Controller
{
    public function __invoke(Request $request, int $id, OrderAccess $access)
    {
        $user = auth()->user()?->fresh();
        abort_unless($user && ($user->isRole('admin') || $user->isRole('superadmin')), 403);

        $order = $this->loadOrder($id);

        $access->view($user, $order);
        abort_unless($order->currentQuote !== null, 404);

        // URL bertanda tangan (tanpa cookie login) agar bisa diambil aplikasi Bluetooth Print di HP.
        // Signature relatif supaya tetap valid baik diakses lewat IP Wi-Fi lokal maupun domain HTTPS.
        $host = $request->getSchemeAndHttpHost();
        $expires = now()->addMinutes(60);
        $btUrls = [];
        foreach (['80', '58'] as $paper) {
            $btUrls[$paper] = $host.URL::temporarySignedRoute(
                'invoice.bluetooth.json',
                $expires,
                ['id' => $order->id, 'paper' => $paper],
                absolute: false
            );
        }

        return response()
            ->view('reports.thermal-invoice', [
                'order' => $order,
                'quote' => $order->currentQuote,
                'totals' => $order->currentQuote->totals(),
                'cashier' => $user,
                'btUrls' => $btUrls,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Response JSON untuk aplikasi "Bluetooth Print" (mate.bluetoothprint).
     * Diproteksi middleware `signed:relative` + throttle di routes/web.php.
     */
    public function bluetoothJson(Request $request, int $id)
    {
        $order = $this->loadOrder($id);
        abort_unless($order->currentQuote !== null, 404);

        // Default 58mm (32 kolom); 80mm (48 kolom) hanya jika diminta eksplisit.
        $cols = $request->query('paper') === '80' ? 48 : 32;
        $divider = str_repeat('-', $cols);
        $quote = $order->currentQuote;
        $totals = $quote->totals();

        $invoiceNo = 'INV-'.$order->created_at->timezone(config('puro.timezone'))->format('Ymd').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
        $method = ($order->payment_method ?? 'QRIS') === 'CASH' ? 'TUNAI' : 'QRIS';
        $paymentLabel = match (true) {
            $order->verifiedPayment?->submission !== null => 'LUNAS - '.$method,
            $order->status === 'PENDING_PAYMENT' => 'MENUNGGU VERIFIKASI',
            $order->status === 'CANCELLED' => 'DIBATALKAN',
            default => 'BELUM LUNAS - '.$method,
        };
        $promoCode = $order->promotionVersion?->promotion?->code;

        $entries = [];
        // type 0 = text; align 0 kiri, 1 tengah; format 0 normal
        $text = function (string $content, int $bold = 0, int $align = 0) use (&$entries): void {
            $clean = str_replace(["\r", "\n", '–', '—', '·'], ['', ' ', '-', '-', '-'], $content);
            $entries[] = (object) [
                'type' => 0,
                'content' => trim($clean) === '' ? ' ' : $clean,
                'bold' => $bold,
                'align' => $align,
                'format' => 0,
            ];
        };

        // Header
        $text('PURO SHOES CARE', 1, 1);
        foreach ($this->wrapWords((string) $order->branch->area, $cols) as $line) {
            $text($line, 0, 1);
        }
        $text($divider);

        // Info pesanan (prefix 11 karakter: kode order 21 karakter pas 1 baris di 58mm)
        $meta = [
            ['Invoice', $invoiceNo],
            ['Order', (string) $order->access_code],
            ['Tanggal', Puro::date($order->created_at)],
            ['Pelanggan', (string) $order->customer_name],
            ['WhatsApp', (string) $order->customer_phone],
        ];
        foreach ($meta as [$label, $value]) {
            $prefix = str_pad($label, 9).': ';
            foreach ($this->wrapWords($value, $cols - strlen($prefix)) as $i => $line) {
                $text(($i === 0 ? $prefix : str_repeat(' ', strlen($prefix))).$line);
            }
        }

        // Status pembayaran
        $text($divider);
        $text($paymentLabel, 1, 1);
        $text($divider);

        // Detail pesanan
        $text('DETAIL PESANAN', 1);
        $text(' ');

        if ($quote->kind === 'LOGISTICS') {
            $text('1. Biaya Penjemputan');
            foreach ($this->leftRight('Logistik kurir', Puro::money($totals['pickup_fee']), $cols, '   ') as $line) {
                $text($line);
            }
        } else {
            $groups = $quote->lines
                ->groupBy(fn ($line) => mb_strtolower(trim($line->item?->item_description ?? '')).'|'.$line->unit_price.'|'.$line->express_fee)
                ->values();

            foreach ($groups as $idx => $group) {
                $first = $group->first();
                $qty = $group->count();
                $desc = $first->item?->item_description ?: 'Barang';

                foreach ($this->wrapWords(($idx + 1).'. '.$order->tariff->display_name, $cols) as $line) {
                    $text($line);
                }
                foreach ($this->leftRight($desc.' ('.$qty.' pcs)', Puro::money($first->unit_price * $qty), $cols, '   ') as $line) {
                    $text($line);
                }
                if ($first->express_fee * $qty > 0) {
                    foreach ($this->leftRight('+ One Day ('.$qty.' pcs)', Puro::money($first->express_fee * $qty), $cols, '   ') as $line) {
                        $text($line);
                    }
                }
                if ($idx < $groups->count() - 1) {
                    $text(' ');
                }
            }
        }

        // Ringkasan
        $text($divider);
        foreach ($this->leftRight('Subtotal', Puro::money($totals['subtotal']), $cols) as $line) {
            $text($line);
        }
        foreach ($this->leftRight('Delivery', $totals['pickup_fee'] > 0 ? Puro::money($totals['pickup_fee']) : '-', $cols) as $line) {
            $text($line);
        }
        if ($totals['discount'] > 0) {
            foreach ($this->leftRight('Diskon'.($promoCode ? ' ('.$promoCode.')' : ''), '-'.Puro::money($totals['discount']), $cols) as $line) {
                $text($line);
            }
        }
        foreach ($this->leftRight('TOTAL', Puro::money($totals['total']), $cols) as $line) {
            $text($line, 1);
        }
        $text($divider);

        // Footer
        $text(' ');
        foreach ($this->wrapWords('Terima kasih telah memilih PURO.', $cols) as $line) {
            $text($line, 0, 1);
        }
        $text(' ');
        foreach ($this->wrapWords('Simpan nota ini untuk pengambilan dan pengecekan progres pesanan.', $cols) as $line) {
            $text($line, 0, 1);
        }
        $text(' ');
        $text('Pure Care, Pure Solution.', 1, 1);
        $text(' ');
        $text(' ');

        return response(json_encode($entries, JSON_FORCE_OBJECT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200)
            ->header('Content-Type', 'application/json; charset=utf-8')
            ->header('Cache-Control', 'no-store, private');
    }

    private function loadOrder(int $id): Order
    {
        return Order::with([
            'branch',
            'tariff',
            'items',
            'promotionVersion.promotion',
            'currentQuote.lines.item',
            'verifiedPayment.submission.reviewer',
        ])->findOrFail($id);
    }

    /**
     * @return list<string>
     */
    private function wrapWords(string $text, int $maxLen): array
    {
        $maxLen = max(8, $maxLen);
        $clean = trim(preg_replace('/\s+/', ' ', str_replace(['–', '—', '·'], '-', $text)) ?? '');
        if ($clean === '') {
            return [' '];
        }

        $lines = [];
        $current = '';
        foreach (explode(' ', $clean) as $word) {
            while (mb_strlen($word) > $maxLen) {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                $lines[] = mb_substr($word, 0, $maxLen);
                $word = mb_substr($word, $maxLen);
            }
            if ($current === '') {
                $current = $word;
            } elseif (mb_strlen($current) + 1 + mb_strlen($word) <= $maxLen) {
                $current .= ' '.$word;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines ?: [' '];
    }

    /**
     * Teks kiri + nominal rata kanan dalam lebar kolom tetap.
     *
     * @return list<string>
     */
    private function leftRight(string $left, string $right, int $cols, string $indent = ''): array
    {
        $right = trim($right);
        $wrapped = $this->wrapWords($left, $cols - mb_strlen($indent) - mb_strlen($right) - 1);
        $last = count($wrapped) - 1;
        $out = [];
        foreach ($wrapped as $i => $part) {
            if ($i < $last) {
                $out[] = $indent.$part;
            } else {
                $spaces = max(1, $cols - mb_strlen($indent) - mb_strlen($part) - mb_strlen($right));
                $out[] = $indent.$part.str_repeat(' ', $spaces).$right;
            }
        }

        return $out;
    }
}
