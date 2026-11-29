<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Branch;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
class AuditLogs extends Component
{
    use WithPagination;

    #[Url]
    public string $branch = '';

    #[Url]
    public string $role = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $search = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['branch', 'role', 'category', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('branch', 'role', 'category', 'search');
        $this->resetPage();
    }

    public function render()
    {
        $actor = auth()->user()?->fresh();
        abort_unless($actor && $actor->active, 403);

        $isSuper = $actor->isRole('superadmin');
        $isAdmin = $actor->isRole('admin');

        $query = AuditLog::with(['actor.role', 'branch'])
            ->visibleTo($actor)
            ->where('entity_type', '<>', 'seed');

        if ($isSuper && $this->branch !== '') {
            if ($this->branch === 'global') {
                $query->whereNull('branch_id');
            } elseif (ctype_digit($this->branch)) {
                $query->where('branch_id', (int) $this->branch);
            }
        }

        if ($isSuper && $this->role !== '') {
            $query->where('actor_role', $this->role);
        }

        match ($this->category) {
            'order_status' => $query->whereIn('action', ['ORDER_CREATED', 'ORDER_STATUS', 'ASSIGN_COURIER', 'ASSIGN_TECH']),
            'payment' => ($isSuper || $isAdmin) ? $query->whereIn('action', ['PAYMENT_VERIFIED', 'PAYMENT_REJECTED']) : $query->whereRaw('1=0'),
            'superadmin' => $isSuper ? $query->where('actor_role', 'superadmin') : $query->whereRaw('1=0'),
            default => null,
        };

        if ($term = trim(mb_substr($this->search, 0, 100))) {
            $safe = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
            $query->where(fn ($q) => $q
                ->where('safe_summary', 'ilike', $safe)
                ->orWhere('action', 'ilike', $safe)
                ->orWhere('entity_key', 'ilike', $safe));
        }

        $logs = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
        $branches = $isSuper ? Branch::orderBy('id')->get(['id', 'name']) : collect();

        return view('livewire.audit-logs', [
            'actor' => $actor,
            'logs' => $logs,
            'branches' => $branches,
            'isSuper' => $isSuper,
            'isAdmin' => $isAdmin,
        ])->title('Audit Log · PURO');
    }
}
