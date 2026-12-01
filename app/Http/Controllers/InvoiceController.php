<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderAccess;

class InvoiceController extends Controller
{
    public function __invoke(int $id, OrderAccess $access)
    {
        $user = auth()->user()?->fresh();
        abort_unless($user && ($user->isRole('admin') || $user->isRole('superadmin')), 403);

        $order = Order::with([
            'branch',
            'tariff',
            'items',
            'promotionVersion.promotion',
            'currentQuote.lines.item',
            'verifiedPayment.submission.reviewer',
        ])->findOrFail($id);

        $access->view($user, $order);
        abort_unless($order->currentQuote !== null, 404);

        return response()
            ->view('reports.thermal-invoice', [
                'order' => $order,
                'quote' => $order->currentQuote,
                'totals' => $order->currentQuote->totals(),
                'cashier' => $user,
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
