<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class PriceQuote extends Record
{
    private ?array $cachedTotals = null;

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function lines()
    {
        return $this->hasMany(QuoteItem::class, 'quote_id')->with('item')->orderBy('order_item_id');
    }

    public function submissions()
    {
        return $this->hasMany(PaymentSubmission::class, 'quote_id')->orderBy('attempt_no');
    }

    public function latestSubmission()
    {
        return $this->hasOne(PaymentSubmission::class, 'quote_id')->ofMany('attempt_no', 'max');
    }

    public function setPreloadedTotals(array $totals): void
    {
        $this->cachedTotals = $totals;
    }

    public static function preloadTotals(iterable $quotes): void
    {
        $pending = [];
        foreach ($quotes as $quote) {
            if ($quote instanceof self && $quote->cachedTotals === null && $quote->id) {
                $pending[$quote->id] = $quote;
            }
        }
        if ($pending === []) {
            return;
        }
        $rows = DB::table('quote_totals')->whereIn('quote_id', array_keys($pending))->get()->keyBy('quote_id');
        foreach ($pending as $id => $quote) {
            $row = $rows->get($id);
            $quote->setPreloadedTotals($row
                ? collect((array) $row)->only(['subtotal', 'discount', 'pickup_fee', 'total'])->map(fn ($v) => (int) $v)->all()
                : ['subtotal' => 0, 'discount' => 0, 'pickup_fee' => 0, 'total' => 0]);
        }
    }

    public function totals(): array
    {
        if ($this->cachedTotals !== null) {
            return $this->cachedTotals;
        }
        $t = DB::table('quote_totals')->where('quote_id', $this->id)->first();

        return $this->cachedTotals = collect((array) $t)->only(['subtotal', 'discount', 'pickup_fee', 'total'])->map(fn ($v) => (int) $v)->all();
    }
}
