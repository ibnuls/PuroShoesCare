@use('App\Support\Puro')
<div>
    <div class="dashboard-intro">
        <div>
            <span class="eyebrow">WALK-IN COUNTER / {{ mb_strtoupper($branch?->name ?? 'CABANG') }}</span>
            <h1>Input Pesanan Offline</h1>
            <p>Catat pesanan customer yang datang langsung ke cabang. Barang otomatis tercatat diterima di cabang.</p>
        </div>
        <div class="dashboard-intro-actions">
            <a class="btn btn-ghost btn-sm" href="{{ route('staff.dashboard') }}" wire:navigate>← Kembali ke Dashboard</a>
        </div>
    </div>

    @include('partials.feedback')

    <div class="order-grid">
        <div class="panel panel-pad">
            <form wire:submit="submit">
                @if (! $branch || ! $branch->active)
                    <div class="notice warn" style="margin: 0 0 16px">
                        <strong>Cabang Tidak Aktif / Tidak Tersedia:</strong> {{ $actor->isRole('superadmin') ? 'Belum ada cabang aktif yang bisa dipilih. Aktifkan cabang terlebih dahulu di menu Manajemen.' : 'Cabang Anda sedang non-aktif sehingga pesanan offline tidak dapat dibuat saat ini. Hubungi Super Admin.' }}
                    </div>
                @endif
                <div class="form-section-title">01 — DATA CUSTOMER &amp; LAYANAN</div>
                <div class="form-grid">
                    @if ($actor->isRole('superadmin'))
                        <div class="field-wrap full">
                            <label for="of-branch">Cabang penerimaan *</label>
                            <select class="field" id="of-branch" wire:model.live="d.branch" required>
                                @foreach ($branches as $item)
                                    <option value="{{ $item->id }}">{{ $item->name }} · {{ $item->area }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="field-wrap">
                        <label for="of-name">Nama customer *</label>
                        <input class="field" id="of-name" type="text" wire:model="d.name" maxlength="100" placeholder="Nama lengkap customer" required>
                    </div>
                    <div class="field-wrap">
                        <label for="of-phone">Nomor WhatsApp *</label>
                        <input class="field" id="of-phone" type="tel" wire:model="d.phone" maxlength="22" placeholder="08xxxxxxxxxx" required>
                    </div>
                    <div class="field-wrap">
                        <label for="of-service">Jenis layanan *</label>
                        <select class="field" id="of-service" wire:model.live="d.service" required>
                            @foreach ($services->groupBy('category.name') as $label => $group)
                                <optgroup label="{{ $label }}">
                                    @foreach ($group as $item)
                                        <option value="{{ $item->id }}">{{ $item->latestTariff->display_name }} — {{ Puro::tariffPrice($item->latestTariff) }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </div>
                    <div class="field-wrap">
                        <label for="of-qty">Jumlah barang (1–20) *</label>
                        <input class="field" id="of-qty" type="number" min="1" max="20" step="1" wire:model.live.debounce.250ms="quantity" required>
                    </div>
                </div>

                @if ($tariff?->express_available)
                    <label class="v3610-express">
                        <input type="checkbox" wire:model.live="d.express">
                        <span>
                            <strong>One Day / 24 Hours · +{{ Puro::money($tariff->express_price) }} per {{ $tariff->unit }}</strong>
                            <small>Tambahan biaya pengerjaan cepat disepakati bersama customer di tempat.</small>
                        </span>
                    </label>
                @endif

                <div class="form-section-title">02 — RINCIAN BARANG {{ $tariff && $tariff->pricing_mode !== 'FIXED' ? '& HARGA KESEPAKATAN' : '' }}</div>
                <div class="notice warn" style="margin: 0 0 14px">
                    <strong>Perhatian Harga:</strong> Pastikan cek fisik barang bersama customer — harga menyesuaikan tingkat keparahan kondisi barang{{ $tariff && $tariff->pricing_mode === 'RANGE' ? ' (' . Puro::tariffPrice($tariff) . ' per ' . $tariff->unit . ')' : '' }}.
                </div>

                @foreach ($d['items'] as $idx => $item)
                    <fieldset class="item-editor" wire:key="offline-item-{{ $idx }}">
                        <legend>Barang #{{ $idx + 1 }}</legend>
                        <div class="form-grid">
                            <div class="field-wrap {{ $tariff && $tariff->pricing_mode !== 'FIXED' ? '' : 'full' }}">
                                <label for="of-desc-{{ $idx }}">Jenis / merk barang *</label>
                                <input class="field" id="of-desc-{{ $idx }}" type="text" wire:model="d.items.{{ $idx }}.description" maxlength="150" placeholder="Contoh: Sepatu Nike Air Force 1 putih" required>
                            </div>
                            @if ($tariff && $tariff->pricing_mode !== 'FIXED')
                                <div class="field-wrap">
                                    <label for="of-price-{{ $idx }}">Harga barang #{{ $idx + 1 }} (Rp) *</label>
                                    <input class="field" id="of-price-{{ $idx }}" type="number" min="{{ $tariff->min_price ?? 1 }}" @if($tariff->max_price) max="{{ $tariff->max_price }}" @endif step="1" wire:model.live.debounce.250ms="d.items.{{ $idx }}.price" required>
                                </div>
                            @endif
                            <div class="field-wrap full">
                                <label for="of-cond-{{ $idx }}">Catatan kondisi awal (opsional)</label>
                                <input class="field" id="of-cond-{{ $idx }}" type="text" wire:model="d.items.{{ $idx }}.condition" maxlength="500" placeholder="Contoh: lecet samping kiri, noda lumpur">
                            </div>
                        </div>
                    </fieldset>
                @endforeach

                <div class="form-section-title">03 — PENGAMBILAN SETELAH SELESAI</div>
                <div class="choice-row" style="grid-template-columns: repeat(2, minmax(0, 1fr))">
                    @foreach ([
                        'DROPOFF' => ['Ambil sendiri di cabang', 'Customer datang mengambil barang saat selesai'],
                        'DELIVERY' => ['Diantar kurir ke alamat', 'Barang diantar kurir cabang saat selesai (gratis pengembalian)'],
                    ] as $val => [$label, $detail])
                        <label class="choice-card"><input type="radio" name="offline_mode" value="{{ $val }}" wire:model.live="d.mode"><strong>{{ $label }}</strong><span>{{ $detail }}</span></label>
                    @endforeach
                </div>

                @if ($d['mode'] === 'DELIVERY')
                    <div class="field-wrap" style="margin-top: 14px">
                        <label for="of-address">Alamat pengantaran *</label>
                        <input class="field" id="of-address" type="text" wire:model="d.address" maxlength="500" placeholder="Alamat lengkap tujuan pengantaran kembali" required>
                    </div>
                @endif

                <div class="form-section-title">04 — METODE PEMBAYARAN</div>
                <div class="choice-row" style="grid-template-columns: repeat(2, minmax(0, 1fr))">
                    @foreach ([
                        'CASH' => ['Tunai / Cash', 'Bayar uang tunai di kasir tanpa QRIS'],
                        'QRIS' => ['QRIS Cabang', 'Scan kode QRIS cabang & verifikasi referensi'],
                    ] as $val => [$label, $detail])
                        <label class="choice-card"><input type="radio" name="offline_pay" value="{{ $val }}" wire:model.live="d.payment_method"><strong>{{ $label }}</strong><span>{{ $detail }}</span></label>
                    @endforeach
                </div>

                @if ($d['payment_method'] === 'CASH')
                    <label class="v3610-express" style="margin-top: 14px">
                        <input type="checkbox" wire:model.live="d.paid_now">
                        <span>
                            <strong>Uang tunai sudah diterima sekarang (Langsung Lunas)</strong>
                            <small>Jika dicentang, pembayaran langsung tercatat terverifikasi dan pesanan siap ditugaskan ke teknisi. Jika belum dibayar sekarang, hilangkan centang.</small>
                        </span>
                    </label>
                @else
                    @php($qr = $branch?->qrisAccount?->latestVersion)
                    <div class="notice" style="margin-top: 14px">
                        @if ($qr)
                            <strong>QRIS {{ $branch->qrisAccount->group_name }}:</strong> Tunjukkan QRIS cabang kepada customer, lalu customer/admin dapat mengunggah bukti melalui link tracking pesanan.
                            <div style="margin-top: 10px"><img class="payment-qr" src="{{ $qr->media->url }}" alt="QRIS Cabang" style="max-width: 200px"></div>
                        @else
                            <strong>Perhatian:</strong> Grup QRIS cabang ini belum memiliki gambar QRIS aktif.
                        @endif
                    </div>
                @endif

                <div class="form-grid" style="margin-top: 16px">
                    <div class="field-wrap">
                        <label for="of-photo">Foto penerimaan barang (opsional)</label>
                        <input class="field" id="of-photo" type="file" wire:model="receiptPhoto" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="field-wrap">
                        <label for="of-notes">Catatan tambahan (opsional)</label>
                        <input class="field" id="of-notes" type="text" wire:model="d.notes" maxlength="1000" placeholder="Permintaan khusus customer">
                    </div>
                </div>

                <button class="btn btn-dark btn-wide" type="submit" @disabled(!$tariff || !$branch || !$branch->active) wire:loading.attr="disabled" wire:target="submit,receiptPhoto" style="margin-top: 18px">
                    {{ $d['payment_method'] === 'CASH' && $d['paid_now'] ? 'Simpan Pesanan & Terima Tunai ↗' : 'Simpan Pesanan Offline ↗' }}
                </button>
            </form>
        </div>

        <aside class="panel quote-panel">
            <div class="quote-cover"><span>WALK-IN SUMMARY</span><img class="shoe-art" src="{{ asset('assets/quote-shoe.svg') }}" alt=""></div>
            <div class="quote-body">
                <h3>Ringkasan kasir<span class="quote-title-dot">.</span></h3>
                @if ($tariff)
                    <div class="summary-row"><span>Cabang</span><strong>{{ $branch?->name ?? '—' }}</strong></div>
                    <div class="summary-row"><span>Layanan</span><strong>{{ $tariff->display_name }} × {{ count($d['items']) }}</strong></div>
                    <div class="summary-row"><span>Metode bayar</span><strong>{{ Puro::PAYMENTS[$d['payment_method']] }}</strong></div>
                    <div class="summary-row"><span>Subtotal</span><strong>{{ $pricesValid ? Puro::money($subtotal) : 'Isi harga barang' }}</strong></div>
                    <div class="summary-row"><span>Promo {{ $promo ? '· ' . $d['promo'] : '' }}</span><strong>−{{ Puro::money($discount) }}</strong></div>
                    <div class="rule quote-rule"></div>
                    <div class="summary-row total"><span>Total tagihan</span><strong>{{ $pricesValid ? Puro::money($total) : '—' }}</strong></div>
                @endif
                <div class="promo-line" style="margin-top: 16px">
                    <input class="field" wire:model="promoInput" placeholder="Kode promo" aria-label="Kode promo" maxlength="32">
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="applyPromo">Pakai</button>
                </div>
            </div>
        </aside>
    </div>
</div>
