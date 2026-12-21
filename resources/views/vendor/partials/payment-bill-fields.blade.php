{{-- Shared bill, amount and date fields used by the cash and e-wallet payment forms. --}}
<div class="mt-5">
    {{-- Bill to pay, showing what is still owed on each. --}}
    <label class="mb-2 block text-xs font-semibold text-slate-600" for="bill-id-{{ $suffix }}">Billing period</label>
    <select id="bill-id-{{ $suffix }}" name="bill_id" class="h-11 w-full rounded-md border border-slate-300 px-3 text-sm" data-bill-select required>
        @foreach ($bills as $bill)
            <option value="{{ $bill->id }}" data-balance="{{ $bill->balance }}" @selected((string) $selectedBill->id === (string) $bill->id)>
                {{ $bill->period_start->format('M Y') }} &middot; Due {{ $bill->due_date->format('M d, Y') }} &middot; PHP {{ number_format((float) $bill->balance, 2) }} remaining
            </option>
        @endforeach
    </select>
    {{-- Remaining balance of the selected bill. --}}
    <div class="mt-4 rounded-md border border-emerald-200 bg-emerald-50 p-3">
        <small class="block text-[10px] font-semibold uppercase tracking-wide text-slate-500">Remaining balance</small>
        <strong class="mt-1 block text-lg text-emerald-900" data-admin-payment-amount>PHP {{ number_format((float) $selectedBill->balance, 2) }}</strong>
    </div>
    {{-- Amount to pay; partial payments are allowed. --}}
    <label class="mb-2 mt-4 block text-xs font-semibold text-slate-600" for="amount-{{ $suffix }}">Amount to pay</label>
    <input id="amount-{{ $suffix }}" name="amount" type="number" min="0.01" max="{{ $selectedBill->balance }}" step="0.01" value="{{ old('amount', $selectedBill->balance) }}" class="h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required data-payment-amount aria-describedby="amount-help-{{ $suffix }}">
    <small id="amount-help-{{ $suffix }}" class="mt-1 block text-xs text-slate-500">You can pay part of the balance. Only verified payments reduce what you owe.</small>
    {{-- Date the payment was made; future dates are blocked. --}}
    <label class="mb-2 mt-4 block text-xs font-semibold text-slate-600" for="paid-at-{{ $suffix }}">Payment date</label>
    <input id="paid-at-{{ $suffix }}" name="paid_at" type="date" max="{{ today()->toDateString() }}" value="{{ old('paid_at', today()->toDateString()) }}" class="h-11 w-full rounded-md border border-slate-300 px-3 text-sm" required>
</div>
