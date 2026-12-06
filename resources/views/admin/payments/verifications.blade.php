<x-layouts.admin title="E-Wallet Payment Review" active="payments">
    <section class="page-heading">
        <h1>E-Wallet payment review</h1>
        <p>Compare the optional payment photo and transaction reference before verifying the vendor's separate e-wallet submission.</p>
    </section>

    @if (session('success'))
        <div class="success-alert" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="form-alert" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section class="vendor-directory-card p-5">
        <div class="panel-title">
            <div><h2>Pending e-wallet submissions</h2><p>Verification does not create or apply a bill payment.</p></div>
            <a href="{{ route('payments') }}">Back to collections</a>
        </div>

        <form method="GET" action="{{ route('payments.verifications') }}" class="mb-5 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-slate-50 p-4">
            <label class="field grow">Find a reference, vendor, or submission<input type="search" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Transaction reference or vendor"></label>
            <button class="app-btn-primary" type="submit">Search</button>
            @if (request()->filled('q'))<a href="{{ route('payments.verifications') }}">Clear</a>@endif
        </form>

        <div class="grid gap-5">
            @forelse ($payments as $payment)
                <article class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                    <div class="grid gap-5 p-5 lg:grid-cols-[minmax(0,1fr)_280px]">
                        <div>
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="m-0 text-base font-bold text-slate-900">{{ $payment->vendor_name }}</h3>
                                    <p class="mb-0 mt-1 text-sm text-slate-500">{{ $payment->payment_method }} &middot; Submitted {{ $payment->paid_at->format('M d, Y') }}</p>
                                </div>
                                <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">Pending review</span>
                            </div>

                            <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reference number</dt><dd class="mt-1 break-all font-bold text-slate-900">{{ $payment->reference_number }}</dd></div>
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</dt><dd class="mt-1 font-bold text-slate-900">PHP {{ number_format((float) $payment->amount, 2) }}</dd></div>
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Submission</dt><dd class="mt-1 font-semibold text-slate-900">#{{ $payment->id }}</dd></div>
                                <div class="rounded-md bg-slate-50 p-3"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment status</dt><dd class="mt-1 font-semibold text-slate-900">Pending verification</dd></div>
                            </dl>

                            <form class="mt-5" method="POST" action="{{ route('payments.verifications.verify', $payment) }}">
                                @csrf
                                @method('PATCH')
                                <button class="app-btn-primary" type="submit">Verify e-wallet reference</button>
                            </form>
                        </div>

                        <aside class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <p class="m-0 text-xs font-semibold uppercase tracking-wide text-slate-500">Payment proof</p>
                            @if ($payment->proof_path)
                                <a class="mt-3 block" href="{{ route('payments.proof', $payment) }}" target="_blank" rel="noopener">
                                    <img class="max-h-72 w-full rounded-md bg-white object-contain" src="{{ route('payments.proof', $payment) }}" alt="Payment proof submitted by {{ $payment->vendor_name }}">
                                </a>
                                <a class="mt-3 inline-block text-sm font-semibold text-emerald-700" href="{{ route('payments.proof', $payment) }}" target="_blank" rel="noopener">Open full-size photo</a>
                            @else
                                <p class="mb-0 mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-800">No payment photo was submitted.</p>
                            @endif
                        </aside>
                    </div>
                </article>
            @empty
                <p class="py-8 text-center text-sm text-slate-500">No pending e-wallet submissions match this search.</p>
            @endforelse
        </div>

        <div class="mt-5">{{ $payments->links() }}</div>
    </section>
</x-layouts.admin>
