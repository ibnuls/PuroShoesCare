@use('App\Support\Puro')
@php
    $step = match ($order->status) {
        'WAITING_PICKUP', 'PICKING_UP', 'WAITING_HANDOVER' => 1,
        'WAITING_TECH', 'CLEANING', 'REWORK' => 2,
        'WAITING_QC' => 3,
        'READY_DELIVERY', 'OUT_FOR_DELIVERY', 'READY_COLLECTION' => 4,
        'COMPLETE' => 5,
        default => 0,
    };
    $labels = ['Pembayaran', 'Penerimaan / penjemputan', 'Pengerjaan teknisi', 'Quality checking', 'Pengantaran / pengambilan', 'Pesanan selesai'];
    $historyAt = fn (array $statuses) => $order->history->whereIn('to_status', $statuses)->last()?->created_at;
    $withTime = fn (string $text, $time) => $time ? $text . ' · ' . Puro::date($time) : $text;
@endphp
<div class="timeline" aria-label="Tahapan pesanan">
    @foreach ($labels as $i => $label)
        @php
            $done = match ($i) {
                0 => (bool) $order->verifiedPayment,
                1 => (bool) $order->receipt,
                5 => $order->status === 'COMPLETE',
                default => $step > $i && $order->currentQuote?->kind !== 'LOGISTICS',
            };
            $current = !$done && $step === $i;
            $doneTime = match ($i) {
                0 => $order->verifiedPayment?->submission?->reviewed_at ?? $historyAt(['WAITING_PICKUP', 'WAITING_HANDOVER', 'WAITING_TECH', 'READY_DELIVERY']),
                1 => $order->receipt?->received_at,
                2 => $order->latestTreatment?->submitted_at ?? $historyAt(['WAITING_QC']),
                3 => $order->latestTreatment?->qc?->checked_at ?? $historyAt(['READY_DELIVERY', 'READY_COLLECTION']),
                4 => $order->returnDelivery?->completed_at ?? $historyAt(['COMPLETE']),
                5 => $historyAt(['COMPLETE']) ?? $order->updated_at,
                default => null,
            };
            $currentTime = match (true) {
                !$current => null,
                $order->status === 'PENDING_PAYMENT' => $order->currentQuote?->latestSubmission?->submitted_at ?? $historyAt(['PENDING_PAYMENT']),
                $order->status === 'PICKING_UP' => $order->tasks->firstWhere('task_type', 'PICKUP')?->started_at ?? $historyAt(['PICKING_UP']),
                $order->status === 'CLEANING' => $order->latestTreatment?->started_at ?? $historyAt(['CLEANING']),
                $order->status === 'WAITING_QC' => $order->latestTreatment?->submitted_at ?? $historyAt(['WAITING_QC']),
                $order->status === 'OUT_FOR_DELIVERY' => $order->tasks->firstWhere('task_type', 'RETURN')?->started_at ?? $historyAt(['OUT_FOR_DELIVERY']),
                default => $historyAt([$order->status]) ?? $order->created_at,
            };
            $message = match (true) {
                $done && $i === 0 => $withTime('Pembayaran terverifikasi', $doneTime),
                $done && $i === 1 => $withTime('Barang diterima', $doneTime),
                $done && $i === 2 => $withTime('Pengerjaan selesai', $doneTime),
                $done && $i === 3 => $withTime('Lolos pemeriksaan QC', $doneTime),
                $done && $i === 4 => $withTime($order->fulfilment_mode === 'DROPOFF' ? 'Diambil di cabang' : 'Pengantaran selesai', $doneTime),
                $done && $i === 5 => $withTime('Pesanan tuntas', $doneTime),
                $done => $withTime('Tahap selesai', $doneTime),
                $current && $order->status === 'PENDING_PAYMENT' => $withTime('Verifikasi pembayaran', $currentTime),
                $current => $withTime(Puro::STATES[$order->status], $currentTime),
                default => 'Belum dimulai',
            };
        @endphp
        <div @class(['timeline-step', 'done' => $done, 'current' => $current]) @if ($current) aria-current="step" @endif>
            <div class="timeline-dot">{{ $done ? '✓' : $i + 1 }}</div><div><h4>{{ $label }}</h4><p>{{ $message }}</p></div>
        </div>
    @endforeach
</div>
