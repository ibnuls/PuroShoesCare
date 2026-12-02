<div wire:poll.6s.visible>
    @php
        $roleLabels = [
            'superadmin' => 'Super Admin',
            'admin' => 'Admin Cabang',
            'tech' => 'Teknisi',
            'qc' => 'Quality Control',
            'courier' => 'Kurir',
            'CUSTOMER' => 'Customer',
            'SYSTEM' => 'Sistem',
        ];
        $categories = [
            '' => 'Semua aktivitas',
            'order_status' => 'Perubahan status order',
        ];
        if ($isSuper || $isAdmin) {
            $categories['payment'] = 'Verifikasi pembayaran';
        }
        if ($isSuper) {
            $categories['superadmin'] = 'Aksi Super Admin';
        }
        $hasFilters = $category !== '' || $search !== '' || ($isSuper && ($branch !== '' || $role !== ''));
    @endphp
    <div class="dashboard-intro">
        <div>
            <span class="eyebrow">IMMUTABLE AUDIT TRAIL / {{ mb_strtoupper($actor->branch?->name ?? 'ALL BRANCHES') }}</span>
            <h1>Audit Log Terpusat</h1>
            <p>{{ $isSuper ? 'Catatan permanen perubahan status order, verifikasi pembayaran, dan aksi Super Admin di seluruh cabang.' : 'Catatan permanen aktivitas ' . ($roleLabels[$actor->role?->code] ?? 'peran Anda') . ' di ' . ($actor->branch?->name ?? 'cabang Anda') . '.' }}</p>
        </div>
        <div class="dashboard-intro-actions">
            <span class="report-tag">Read-only · Permanen</span>
        </div>
    </div>

    <div class="audit-filter-panel">
        <div class="audit-filter-top">
            <div class="filter-bar" aria-label="Filter kategori audit">
                @foreach ($categories as $key => $label)
                    <button type="button" class="filter-chip {{ $category === $key ? 'active' : '' }}" aria-pressed="{{ $category === $key ? 'true' : 'false' }}" wire:click="$set('category', '{{ $key }}')">{{ $label }}</button>
                @endforeach
            </div>
            @if ($hasFilters)
                <button type="button" class="btn btn-ghost btn-sm" wire:click="resetFilters">Reset filter</button>
            @endif
        </div>

        <div class="audit-filter-controls {{ $isSuper ? 'has-super-filters' : '' }}">
            <label class="audit-filter-field">
                <span>Cari catatan</span>
                <input class="field" type="search" wire:model.live.debounce.400ms="search" maxlength="100" placeholder="Cari ringkasan, aksi, atau #ID...">
            </label>

            @if ($isSuper && $branches->isNotEmpty())
                <label class="audit-filter-field">
                    <span>Cabang</span>
                    <select class="field" wire:model.live="branch">
                        <option value="">Semua Cabang</option>
                        <option value="global">Pusat / Global</option>
                        @foreach ($branches as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            @if ($isSuper)
                <label class="audit-filter-field">
                    <span>Role</span>
                    <select class="field" wire:model.live="role">
                        <option value="">Semua Role</option>
                        @foreach ($roleLabels as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table staff-orders-table">
            <thead>
                <tr>
                    <th>Waktu (WIB)</th>
                    <th>Pelaku &amp; Role</th>
                    <th>Cabang</th>
                    <th>Aksi</th>
                    <th>Entitas</th>
                    <th>Ringkasan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr wire:key="audit-{{ $log->id }}">
                        <td><strong>{{ \App\Support\Puro::date($log->created_at) }}</strong></td>
                        <td>
                            <strong>{{ $log->actor?->full_name ?? ($roleLabels[$log->actor_role] ?? 'Sistem') }}</strong>
                            <small>{{ $roleLabels[$log->actor_role] ?? $log->actor_role ?? '-' }}</small>
                        </td>
                        <td>{{ $log->branch?->name ?? 'Pusat / Global' }}</td>
                        <td><span class="pill {{ str_contains($log->action, 'REJECT') || str_contains($log->action, 'ARCHIVE') ? 'red' : (str_contains($log->action, 'VERIFIED') || str_contains($log->action, 'CREATE') ? 'green' : 'blue') }}">{{ $log->action }}</span></td>
                        <td><strong>{{ strtoupper($log->entity_type) }}</strong><small>#{{ $log->entity_key }}</small></td>
                        <td>{{ $log->safe_summary }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty-state">Belum ada catatan audit sesuai filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $logs->links('partials.pagination') }}
</div>
