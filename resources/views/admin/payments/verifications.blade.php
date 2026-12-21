<x-layouts.admin title="Vendor Payment Review" active="payments">
    {{-- Labels and counts for the method and status tabs. --}}
    @php
        $isCash = $methodFilter === 'cash';
        $statusTabs = $isCash
            ? [
                'pending' => ['label' => 'Awaiting cash collection', 'stored' => 'Recorded'],
                'approved' => ['label' => 'Paid / Confirmed', 'stored' => \App\Models\Payment::STATUS_APPROVED],
                'rejected' => ['label' => 'Rejected', 'stored' => \App\Models\Payment::STATUS_REJECTED],
            ]
            : [
                'pending' => ['label' => 'Pending verification', 'stored' => \App\Models\Payment::STATUS_PENDING_VERIFICATION],
                'approved' => ['label' => 'Verified / Approved', 'stored' => \App\Models\Payment::STATUS_APPROVED],
                'rejected' => ['label' => 'Rejected', 'stored' => \App\Models\Payment::STATUS_REJECTED],
            ];
        $statusBadges = [
            'Recorded' => ['Awaiting cash collection', 'bg-amber-100 text-amber-800'],
            \App\Models\Payment::STATUS_PENDING_VERIFICATION => ['Pending verification', 'bg-amber-100 text-amber-800'],
            \App\Models\Payment::STATUS_APPROVED => [$isCash ? 'Paid / Confirmed' : 'Verified / Approved', 'bg-emerald-100 text-emerald-800'],
            \App\Models\Payment::STATUS_REJECTED => ['Rejected', 'bg-rose-100 text-rose-800'],
        ];
    @endphp

    {{-- Page heading: this queue holds submissions, not unpaid bills. --}}
    <section class="page-heading">
        <h1>Vendor payment review</h1>
        <p>This queue shows payment submissions awaiting review, not unpaid bills. A submission does not reduce a bill balance until it is approved or confirmed. If another payment has already cleared the bill, reject the stale submission instead of approving it.</p>
    </section>

    {{-- Success and error messages. --}}
    @if (session('success'))
        <div class="success-alert" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="form-alert" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    {{-- Review queue. --}}
    <section class="vendor-directory-card p-5">
        <div class="panel-title">
            <div>
                <h2>{{ $isCash ? 'Cash payment requests' : 'E-Wallet submissions' }}</h2>
                <p>{{ $isCash ? 'Confirm only after the cash is in hand. Confirming applies the amount to the selected bill once and issues the official receipt.' : 'Approving applies the amount to the bill the vendor selected, once.' }}</p>
            </div>
        </div>

        {{-- E-Wallet / Cash tabs, with how many are waiting in each. --}}
        <nav class="mb-3 flex flex-wrap gap-2" aria-label="Payment method">
            @foreach (['e-wallet' => 'E-Wallet', 'cash' => 'Cash'] as $methodKey => $methodLabel)
                <a href="{{ route('payments.verifications', ['method' => $methodKey]) }}"
                   @class([
                       'rounded-md border px-4 py-2 text-sm font-bold',
                       'border-emerald-800 bg-emerald-50 text-emerald-900' => $methodFilter === $methodKey,
                       'border-slate-200 bg-white text-slate-600' => $methodFilter !== $methodKey,
                   ])
                   @if ($methodFilter === $methodKey) aria-current="page" @endif>
                    {{ $methodLabel }}
                    @if ($pendingCounts[$methodKey] > 0)<span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">{{ $pendingCounts[$methodKey] }} waiting</span>@endif
                </a>
            @endforeach
        </nav>

        {{-- Status tabs: pending, approved, rejected. --}}
        <nav class="mb-4 flex flex-wrap gap-2" aria-label="Submission status">
            @foreach ($statusTabs as $key => $tab)
                <a href="{{ route('payments.verifications', array_filter(['method' => $methodFilter, 'status' => $key, 'q' => request('q')])) }}"
                   @class([
                       'rounded-full border px-4 py-1.5 text-sm font-semibold',
                       'border-emerald-800 bg-emerald-800 text-white' => $statusFilter === $key,
                       'border-slate-200 bg-white text-slate-700' => $statusFilter !== $key,
                   ])
                   @if ($statusFilter === $key) aria-current="page" @endif>
                    {{ $tab['label'] }} ({{ $statusCounts[$tab['stored']] ?? 0 }})
                </a>
            @endforeach
        </nav>

        {{-- Search by vendor, account, reference or receipt number. --}}
        <form method="GET" action="{{ route('payments.verifications') }}" class="mb-5 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
            <input type="hidden" name="method" value="{{ $methodFilter }}">
            <input type="hidden" name="status" value="{{ $statusFilter }}">
            <label class="field grow">Find a vendor, account, reference or receipt<input type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Vendor, account, reference or receipt number"></label>
            <button class="app-btn-primary" type="submit">Search</button>
            @if (request()->filled('q'))<a href="{{ route('payments.verifications', ['method' => $methodFilter, 'status' => $statusFilter]) }}">Clear</a>@endif
        </form>

        <div class="grid gap-5">
            {{-- One card per submission. --}}
            @forelse ($payments as $payment)
                {{-- Bill and balance details used to decide which buttons to show. --}}
                @php
                    $bill = $payment->bill ?? $payment->submissionBill;
                    $stallNumber = $bill?->stall_number ?? $payment->vendor?->stall_number;
                    [$badgeLabel, $badgeClasses] = $statusBadges[$payment->status] ?? [$payment->status, 'bg-slate-100 text-slate-700'];
                    $isPending = $payment->status === $pendingStatus;
                    $billBalanceTooLow = $bill && \App\Models\Bill::cents($bill->balance) < \App\Models\Bill::cents((string) $payment->amount);
                @endphp
                <article class="overflow-hidden rounded-lg border border-slate-200 bg-white" id="payment-{{ $payment->id }}">
                    <div @class(['grid gap-5 p-5', 'lg:grid-cols-[minmax(0,1fr)_300px]' => ! $isCash])>
                        <div>
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="m-0 text-base font-bold text-slate-900">{{ $payment->vendor_name }}</h3>
                                    <p class="mb-0 mt-1 text-sm text-slate-500">{{ $isCash ? 'Cash' : $payment->payment_method }} &middot; Stall {{ $stallNumber ?: 'not assigned' }} &middot; Submission #{{ $payment->id }}</p>
                                </div>
                                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $badgeClasses }}">{{ $badgeLabel }}</span>
                            </div>

                            {{-- Submission details: amount, reference, bill and review history. --}}
                            <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">StallTrack reference</dt><dd class="mt-1 break-all font-bold text-slate-900">{{ $payment->stalltrack_reference }}</dd></div>
                                @if (! $isCash && $payment->reference_number)
                                    <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">E-Wallet transaction reference</dt><dd class="mt-1 break-all font-bold text-slate-900">{{ $payment->reference_number }}</dd></div>
                                @endif
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment amount</dt><dd class="mt-1 font-bold text-slate-900">PHP {{ number_format((float) $payment->amount, 2) }}</dd></div>
                                @unless ($isCash)
                                    <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">E-wallet account name</dt><dd class="mt-1 break-words font-bold text-slate-900">{{ $payment->account_name ?: 'Not provided' }}</dd></div>                                @endunless
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Billing period</dt><dd class="mt-1 font-semibold text-slate-900">
                                    @if ($bill)
                                        {{ $bill->period_start->format('M d, Y') }} – {{ $bill->period_end->format('M d, Y') }}
                                        <small class="block font-normal text-slate-500">Bill #{{ $bill->id }} &middot; {{ $bill->status }} &middot; Balance PHP {{ number_format((float) $bill->balance, 2) }}</small>
                                    @else
                                        No bill selected
                                        <small class="block font-normal text-slate-500">Apply the approved receipt from a bill page later.</small>
                                    @endif
                                </dd></div>
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment date</dt><dd class="mt-1 font-semibold text-slate-900">{{ $payment->paid_at->format('M d, Y') }}</dd></div>
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Submitted</dt><dd class="mt-1 font-semibold text-slate-900">{{ $payment->created_at?->format('M d, Y g:i A') ?? 'Unknown' }}</dd></div>
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment status</dt><dd class="mt-1 font-semibold text-slate-900">{{ $badgeLabel }}</dd></div>
                                @unless ($isPending)
                                    <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $payment->status === \App\Models\Payment::STATUS_REJECTED ? 'Rejected by' : ($isCash ? 'Confirmed by' : 'Approved by') }}</dt><dd class="mt-1 font-semibold text-slate-900">{{ $payment->reviewer?->name ?? $payment->recorder?->name ?? 'Not recorded' }}<small class="block font-normal text-slate-500">{{ ($payment->confirmed_at ?? $payment->reviewed_at)?->format('M d, Y g:i A') }}</small></dd></div>
                                @endunless
                                @if ($payment->hasOfficialReceipt())
                                    <div class="rounded-md bg-emerald-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Official receipt</dt><dd class="mt-1 break-all font-semibold text-slate-900">{{ $payment->receipt_number }}
                                        <span class="mt-2 flex gap-3 text-sm"><a class="font-semibold text-emerald-700" href="{{ route('payments.receipt.show', $payment) }}">View receipt</a><a class="font-semibold text-slate-600" href="{{ route('payments.receipt.download', $payment) }}">Download image</a></span>
                                    </dd></div>
                                @endif
                            </dl>

                            {{-- Reason shown for rejected submissions. --}}
                            @if ($payment->status === \App\Models\Payment::STATUS_REJECTED && $payment->rejection_reason)
                                <p class="mb-0 mt-4 rounded-md bg-rose-50 p-3 text-sm text-rose-800"><strong>Rejection reason:</strong> {{ $payment->rejection_reason }}</p>
                            @endif

                            {{-- Cash requests: confirm the cash was received, or reject. --}}
                            @if ($isPending && $isCash)
                                <div class="mt-5 grid gap-3 sm:grid-cols-2">
                                    {{-- Cannot confirm when the bill no longer has enough balance. --}}
                                    @if ($billBalanceTooLow)
                                        <div class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="status">
                                            This request is PHP {{ number_format((float) $payment->amount, 2) }}, but the linked bill has only PHP {{ number_format((float) $bill->balance, 2) }} remaining. Reject it if the bill was paid through another payment.
                                        </div>
                                    @else
                                        <form method="POST" action="{{ route('payments.verifications.confirm-cash', $payment) }}" class="rounded-md border border-emerald-200 bg-emerald-50 p-3">
                                            @csrf
                                            @method('PATCH')
                                            <p class="m-0 text-xs font-semibold uppercase tracking-wide text-emerald-900">Before confirming</p>
                                            <ul class="mb-0 mt-2 list-disc space-y-1 pl-5 text-xs text-emerald-900">
                                                <li>You received PHP {{ number_format((float) $payment->amount, 2) }} in cash from {{ $payment->vendor_name }}.</li>
                                                <li>The amount will be deducted from {{ $bill ? $bill->period_start->format('F Y') : 'the selected' }} bill and an official receipt will be issued.</li>
                                            </ul>
                                            <label class="mt-3 flex items-start gap-2 text-sm text-slate-800"><input class="mt-1" type="checkbox" name="confirmed" value="1" required><span>I confirm the cash was actually received.</span></label>
                                            <button class="app-btn-primary mt-3 w-full sm:w-auto" type="submit">Confirm cash received</button>
                                        </form>
                                    @endif
                                    {{-- Reject with a reason the vendor will see. --}}
                                    <form method="POST" action="{{ route('payments.verifications.reject', $payment) }}" class="rounded-md border border-rose-200 bg-rose-50 p-3">
                                        @csrf
                                        @method('PATCH')
                                        <label class="field">Reason for rejection<textarea name="rejection_reason" rows="3" maxlength="1000" required placeholder="For example: the bill was already paid, or the cash was never received"></textarea></label>
                                        <button class="mt-3 w-full rounded-md bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white" type="submit">Reject cash request</button>
                                    </form>
                                </div>
                            @endif

                            {{-- E-wallet submissions: approve after checking, or reject. --}}
                            @if ($isPending && ! $isCash)
                                <div class="mt-5 grid gap-3 sm:grid-cols-2">
                                    {{-- Cannot approve without a reference number or when the balance is too low. --}}
                                    @if (blank($payment->reference_number) || $billBalanceTooLow)
                                        <div class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="status">
                                            @if (blank($payment->reference_number))
                                                Waiting for the vendor to upload the transaction reference. Approval is unavailable until it is provided.
                                            @else
                                                This submission is PHP {{ number_format((float) $payment->amount, 2) }}, but the linked bill has only PHP {{ number_format((float) $bill->balance, 2) }} remaining. Do not approve it; reject it if the bill was paid through another payment.
                                            @endif
                                        </div>
                                    @else
                                        {{-- Approve form; the admin must tick that the account details were checked. --}}
                                        <form method="POST" action="{{ route('payments.verifications.verify', $payment) }}" class="rounded-md border border-emerald-200 bg-emerald-50 p-3">
                                            @csrf
                                            @method('PATCH')
                                            <p class="m-0 text-xs font-semibold uppercase tracking-wide text-emerald-900">Before approving</p>
                                            <ul class="mb-0 mt-2 list-disc space-y-1 pl-5 text-xs text-emerald-900">
                                                <li>The market's e-wallet account received PHP {{ number_format((float) $payment->amount, 2) }} on {{ $payment->paid_at->format('M d, Y') }}.</li>
                                                <li>The receipt shows reference <strong class="break-all">{{ $payment->reference_number }}</strong>.</li>
                                                <li>The sender matches {{ $payment->account_name ?: 'the vendor' }}.</li>
                                            </ul>
                                            <label class="mt-3 flex items-start gap-2 text-sm text-slate-800"><input class="mt-1" type="checkbox" name="confirmed" value="1" required><span>I checked the e-wallet account against these details.</span></label>
                                            <button class="app-btn-primary mt-3 w-full" type="submit">Approve payment</button>
                                        </form>
                                    @endif
                                    {{-- Reject with a reason the vendor will see. --}}
                                    <form method="POST" action="{{ route('payments.verifications.reject', $payment) }}" class="rounded-md border border-rose-200 bg-rose-50 p-3">
                                        @csrf
                                        @method('PATCH')
                                        <label class="field">Reason for rejection<textarea name="rejection_reason" rows="3" maxlength="1000" required placeholder="Explain what does not match so the vendor can correct it"></textarea></label>
                                        <button class="mt-3 w-full rounded-md bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white" type="submit">Reject payment</button>
                                    </form>
                                </div>
                            @endif
                        </div>

                        {{-- E-wallet only: the receipt image the vendor uploaded. --}}
                        @unless ($isCash)
                            <aside class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                                <p class="m-0 text-xs font-semibold uppercase tracking-wide text-slate-500">Uploaded receipt</p>
                                @if ($payment->proof_path)
                                    <div class="mt-3">
                                        <x-proof-viewer :payment="$payment" label="View uploaded receipt" />
                                    </div>
                                @else
                                    <p class="mt-3 text-sm text-slate-500">No receipt was attached.</p>
                                @endif
                            </aside>
                        @endunless
                    </div>
                </article>
            {{-- Message when the queue is empty. --}}
            @empty
                <p class="py-8 text-center text-sm text-slate-500">No {{ strtolower($statusTabs[$statusFilter]['label']) }} {{ $isCash ? 'cash payment requests' : 'e-wallet submissions' }} match this search.</p>
            @endforelse
        </div>

        <div class="mt-5">{{ $payments->links() }}</div>
    </section>
</x-layouts.admin>
