<div class="payment-review">
    <h3>Periksa bukti pembayaran · kiriman {{ $s->attempt_no }}</h3>
    <p class="help-text">Menolak bukti memberi customer kesempatan mengirim ulang. Pesanan tetap tersimpan.</p>
    <label class="checkbox-line"><input type="checkbox" wire:model="bankChecked"> Nominal pada bukti pembayaran sudah cocok dengan mutasi masuk.</label>
    <div class="field-wrap"><label for="payment-reason">Alasan jika bukti ditolak</label><textarea class="textarea" id="payment-reason" wire:model="note" maxlength="1000" placeholder="Contoh: foto bukti buram atau dana belum masuk di mutasi"></textarea></div>
    <div class="payment-review-actions">
        <button class="btn btn-dark" type="button" wire:click="review({{ $s->id }}, true)" wire:confirm="Verifikasi pembayaran ini? Pastikan mutasi benar." wire:loading.attr="disabled">Setujui pembayaran</button>
        <button class="btn btn-ghost" type="button" wire:click="review({{ $s->id }}, false)" wire:confirm="Tolak bukti? Customer dapat mengirim ulang.">Tolak bukti pembayaran</button>
    </div>
</div>
