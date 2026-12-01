<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\Service;
use App\Services\Pricing;
use App\Services\Workflow;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
class OfflineBooking extends Component
{
    use WithFileUploads;

    public array $d = [
        'branch' => '',
        'service' => '',
        'name' => '',
        'phone' => '',
        'mode' => 'DROPOFF',
        'address' => '',
        'express' => false,
        'promo' => '',
        'payment_method' => 'CASH',
        'paid_now' => true,
        'notes' => '',
        'items' => [['description' => '', 'condition' => '', 'price' => '']],
        'request_key' => '',
    ];

    public string $quantity = '1';

    public string $promoInput = '';

    public $receiptPhoto;

    private function guard()
    {
        $u = auth()->user()?->fresh();
        abort_unless($u && ($u->isRole('superadmin') || ($u->isRole('admin') && $u->allows('orders.manage'))), 403);

        return $u;
    }

    public function mount(): void
    {
        $u = $this->guard();
        $this->d['request_key'] = (string) Str::uuid();
        $this->d['branch'] = (string) ($u->branch_id ?? Branch::where('active', true)->orderBy('id')->value('id') ?? '');

        $service = Service::where('active', true)->whereNull('archived_at')->whereHas('latestTariff')
            ->with('latestTariff')->orderBy('display_order')->orderBy('id')->first();

        if ($service) {
            $this->d['service'] = (string) $service->id;
            $this->d['items'][0]['price'] = (string) ($service->latestTariff->min_price ?? '');
        }
    }

    public function updatedQuantity(): void
    {
        if (! preg_match('/^(?:[1-9]|1[0-9]|20)$/D', $this->quantity)) {
            return;
        }
        $count = (int) $this->quantity;
        $service = Service::with('latestTariff')->find($this->d['service']);
        $defaultPrice = (string) ($service?->latestTariff?->min_price ?? '');

        $this->d['items'] = array_slice($this->d['items'], 0, $count);
        while (count($this->d['items']) < $count) {
            $this->d['items'][] = [
                'description' => $this->d['items'][0]['description'] ?? '',
                'condition' => '',
                'price' => $defaultPrice,
            ];
        }
    }

    public function updatedDService(): void
    {
        $this->d['express'] = false;
        $service = Service::with('latestTariff')->find($this->d['service']);
        $defaultPrice = (string) ($service?->latestTariff?->min_price ?? '');
        foreach ($this->d['items'] as &$item) {
            $item['price'] = $defaultPrice;
        }
        unset($item);
        $this->resetValidation();
    }

    public function updatedDPaymentMethod(): void
    {
        if ($this->d['payment_method'] !== 'CASH') {
            $this->d['paid_now'] = false;
        }
    }

    public function updatedDBranch(): void
    {
        if (trim($this->d['promo']) !== '' && ! app(Pricing::class)->promotion($this->d['promo'], (int) $this->d['branch'])) {
            $this->d['promo'] = '';
        }
    }

    public function applyPromo(Pricing $pricing): void
    {
        $this->validate(['promoInput' => 'nullable|regex:/^[A-Za-z0-9-]{3,32}$/D']);
        $code = strtoupper(trim($this->promoInput));
        if ($code !== '' && ! $pricing->promotion($code, (int) $this->d['branch'])) {
            $this->addError('promoInput', 'Kode promo tidak berlaku untuk cabang ini.');

            return;
        }
        $this->d['promo'] = $code;
    }

    public function submit(Workflow $workflow)
    {
        $u = $this->guard();
        $this->validate([
            'quantity' => ['required', 'regex:/^(?:[1-9]|1[0-9]|20)$/D'],
            'receiptPhoto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        $this->updatedQuantity();

        $order = $workflow->bookOffline($u, $this->d, $this->receiptPhoto);
        session()->flash('success', 'Pesanan offline ' . $order->access_code . ' berhasil dibuat.');
        $this->redirectRoute('staff.order', ['id' => $order->id], navigate: true);
    }

    public function render(Pricing $pricing)
    {
        $u = $this->guard();
        $services = Service::where('active', true)->whereNull('archived_at')->whereHas('latestTariff')
            ->with('latestTariff', 'category')->orderBy('display_order')->orderBy('id')->get();
        $service = $services->firstWhere('id', (int) $this->d['service']);
        $tariff = $service?->latestTariff;

        $branches = $u->isRole('superadmin')
            ? Branch::where('active', true)->with('qrisAccount.latestVersion.media')->orderBy('id')->get()
            : Branch::whereKey($u->branch_id)->with('qrisAccount.latestVersion.media')->get();
        $branch = $branches->firstWhere('id', (int) $this->d['branch']) ?? $branches->first();

        $promo = ($tariff && $branch && $this->d['promo'] !== '') ? $pricing->promotion($this->d['promo'], $branch->id) : null;

        $subtotal = 0;
        $pricesValid = true;
        if ($tariff) {
            $expressFee = ($this->d['express'] && $tariff->express_available) ? (int) $tariff->express_price : 0;
            foreach ($this->d['items'] as $item) {
                $unit = $tariff->pricing_mode === 'FIXED' ? (int) $tariff->min_price : (int) ($item['price'] ?? 0);
                if ($unit <= 0) {
                    $pricesValid = false;
                }
                $subtotal += max(0, $unit) + $expressFee;
            }
        }
        $discount = ($promo && $subtotal > 0) ? min((int) $promo->cap_amount, (int) round($subtotal * $promo->percent / 100)) : 0;
        $total = max(0, $subtotal - $discount);

        return view('livewire.offline-booking', [
            'actor' => $u,
            'services' => $services,
            'service' => $service,
            'tariff' => $tariff,
            'branches' => $branches,
            'branch' => $branch,
            'promo' => $promo,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
            'pricesValid' => $pricesValid,
        ])->title('Input Pesanan Offline · PURO');
    }
}
