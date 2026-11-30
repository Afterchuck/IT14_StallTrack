<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Stall;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CollectorController extends Controller
{
    public function vendor(Vendor $vendor): View
    {
        $rental = Rental::with([
            'stall',
            'bills' => fn (Builder $query) => $query->outstanding()->orderBy('due_date'),
        ])->where('vendor_id', $vendor->id)->active()->latest()->first();

        abort_unless($rental !== null, 404);

        $bill = $rental->bills->first();

        return view('Collector.vendor', [
            'vendor' => $vendor,
            'rental' => $rental,
            'stall' => $rental->stall,
            'bill' => $bill,
            'payments' => Payment::where('vendor_id', $vendor->id)
                ->where('status', 'Paid')
                ->latest('paid_at')
                ->limit(3)
                ->get(),
            'qrReference' => 'ST-'.$vendor->id.'-'.($bill?->id ?? $rental->id),
        ]);
    }

    public function dashboard(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $today = today();
        $rentals = Rental::with(['vendor', 'stall', 'bills' => fn (Builder $query) => $query->outstanding()->orderBy('due_date')])
            ->active()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereHas('vendor', fn (Builder $vendors) => $vendors->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('stall', fn (Builder $stalls) => $stalls->where('stall_number', 'like', "%{$search}%"));
                });
            })
            ->orderBy('stall_id')
            ->get();

        $todayPayments = Payment::whereDate('paid_at', $today)->where('status', 'Paid');
        $cashMethods = ['Cash', 'Cash (Handover)', 'Cash (Hand-over)'];
        $cashToday = (clone $todayPayments)->whereIn('payment_method', $cashMethods)->sum('amount');
        $digitalToday = (clone $todayPayments)->whereNotIn('payment_method', $cashMethods)->sum('amount');

        return view('Collector.dashboard', [
            'rentals' => $rentals,
            'totalVendors' => Vendor::where('approval_status', 'Approved')->count(),
            'totalStalls' => Stall::count(),
            'cashToday' => $cashToday,
            'digitalToday' => $digitalToday,
            'collectedToday' => $cashToday + $digitalToday,
            'expectedToday' => Bill::outstanding()->whereDate('due_date', $today)->sum('amount'),
        ]);
    }
}
