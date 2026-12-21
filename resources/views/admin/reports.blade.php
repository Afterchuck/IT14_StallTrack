<x-layouts.admin title="Reports" active="reports">
    {{-- Page heading with the timeframe buttons. --}}
    <section class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div class="page-heading mb-0">
            <h1>Reports</h1>
            <p>Review registration, occupancy, collections, and treasury activity.</p>
        </div>
        <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1 text-sm shadow-sm" role="group" aria-label="Collection timeframe">
            <button type="button" class="rounded-md px-4 py-2 text-slate-500 hover:bg-slate-100" data-report-period="week" aria-pressed="false">Weeks</button>
            <button type="button" class="rounded-md bg-emerald-700 px-4 py-2 font-semibold text-white" data-report-period="month" aria-pressed="true">Months</button>
            <button type="button" class="rounded-md px-4 py-2 text-slate-500 hover:bg-slate-100" data-report-period="year" aria-pressed="false">Yearly</button>
        </div>
    </section>

    {{-- Validation error. --}}
    @if ($errors->any())<div class="form-alert mb-4" role="alert">{{ $errors->first() }}</div>@endif
    {{-- Filters: market section and date range. --}}
    <form method="GET" action="{{ route('reports') }}" class="mb-5 grid gap-4 rounded-lg border border-slate-200 bg-white p-5 shadow-sm md:grid-cols-2 xl:grid-cols-5">
        <label class="field">Section<select name="section"><option value="">All sections</option>@foreach ($sections as $section)<option value="{{ $section }}" @selected(request('section') === $section)>{{ $section }}</option>@endforeach</select></label>
        <label class="field">From<input type="date" name="from" value="{{ request('from') }}"></label>
        <label class="field">To<input type="date" name="to" value="{{ request('to') }}"></label>
        <label class="field">Search activity<input type="search" name="search" maxlength="100" value="{{ request('search') }}" placeholder="Description, action, staff"></label>
        <label class="field">Action<select name="action"><option value="">All actions</option>@foreach ($actions as $action)<option value="{{ $action }}" @selected(request('action') === $action)>{{ ucfirst($action) }}</option>@endforeach</select></label>
        <div class="flex items-center gap-4 md:col-span-2 xl:col-span-5">
            <button type="submit" class="app-btn-primary">Filter reports</button><a class="text-sm font-semibold text-emerald-700" href="{{ route('reports') }}">Reset</a>
        </div>
        <p class="m-0 text-xs text-slate-500 md:col-span-2 xl:col-span-5">Timeframe buttons update collection totals and the chart instantly. Click Filter reports to apply dates to activity too. Section filters current stall/vendor statistics and balances.</p>
    </form>

    {{-- Summary cards: vendors, active vendors, occupancy and paid income. --}}
    <section class="vendor-summary-grid mb-5" aria-label="Report summary">
        <article><small>Total vendors</small><strong>{{ $vendorCounts['total'] }}</strong><span class="mt-2 block text-xs text-slate-500">{{ $vendorCounts['active'] }} active</span></article>
        <article><small>Active vendors</small><strong>{{ $vendorCounts['active'] }}</strong><span class="mt-2 block text-xs text-slate-500">{{ $vendorCounts['pending'] }} pending review</span></article>
        <article><small>Occupancy</small><strong>{{ $stallCounts['total'] ? number_format($stallCounts['occupied'] / $stallCounts['total'] * 100, 0) : 0 }}%</strong><span class="mt-2 block text-xs text-slate-500">{{ $stallCounts['occupied'] }} / {{ $stallCounts['total'] }} stalls</span></article>
        <article><small>Paid income</small><strong>₱{{ number_format((float) $paidIncome, 2) }}</strong><span class="mt-2 block text-xs text-slate-500">Selected date range</span></article>
    </section>

    {{-- Collections chart, drawn by resources/js/app.js from the daily totals. --}}
    <section class="vendor-directory-card mb-5 p-5 sm:p-6">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h2 class="m-0 text-lg font-bold text-slate-900" data-report-chart-title>Paid income by month</h2>
            <div class="flex gap-4 text-xs text-slate-500"><span class="flex items-center gap-2"><i class="size-2.5 rounded-full bg-emerald-700"></i>Collected</span></div>
        </div>
        <div class="flex h-48 items-end justify-around gap-3 border-b border-slate-200 px-2" data-report-chart data-daily-collections='@json($dailyCollections)'></div>
        <p class="m-0 hidden py-12 text-center text-sm text-slate-500" data-report-empty>No paid income has been recorded for this timeframe.</p>
    </section>

    {{-- Occupancy for each market section. --}}
    <section class="vendor-directory-card mb-5">
        <header class="px-5 py-5 sm:px-6"><h2 class="m-0 text-lg font-bold text-slate-900">Occupancy by market section</h2></header>
        <div class="vendor-directory-scroll">
            <table class="vendor-directory-table">
                <thead><tr><th>Section</th><th>Total stalls</th><th>Occupied</th><th>Available</th><th>Occupancy</th></tr></thead>
                <tbody>
                    @forelse ($sectionStats as $section)
                        @php($occupancyRate = $section['total'] ? $section['occupied'] / $section['total'] * 100 : 0)
                        <tr>
                            <td class="font-semibold text-slate-800">{{ $section['section'] }}</td><td>{{ $section['total'] }}</td><td>{{ $section['occupied'] }}</td><td>{{ $section['available'] }}</td>
                            <td><div class="flex min-w-28 items-center gap-3"><span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><span class="block h-full rounded-full bg-emerald-700" style="width: {{ $occupancyRate }}%"></span></span><span>{{ number_format($occupancyRate, 0) }}%</span></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center">No stalls found for this section.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Collections split into cash, digital and other. --}}
    <section class="vendor-summary-grid mb-5" aria-label="Collection breakdown">
        <article><small>Total collected</small><strong data-collection-total>?{{ number_format((float) $paidIncome, 2) }}</strong><span class="mt-2 block text-xs text-slate-500">Confirmed payments in selected period</span></article>
        <article><small>Cash on hand</small><strong class="text-emerald-700" data-collection-cash>?{{ number_format((float) $cashCollected, 2) }}</strong><span class="mt-2 block text-xs text-slate-500">Payments recorded as cash</span></article>
        <article><small>Digital / E-wallet</small><strong data-collection-digital>?{{ number_format((float) $digitalCollected, 2) }}</strong><span class="mt-2 block text-xs text-slate-500">Bank transfer and E-Wallet</span></article>
        <article><small>Other / unclassified</small><strong data-collection-other>?{{ number_format((float) $otherCollected, 2) }}</strong><span class="mt-2 block text-xs text-slate-500">Methods not categorized above</span></article>
    </section>

    {{-- Recent staff activity log. --}}
    <section class="vendor-directory-card">
        <header class="px-5 py-5 sm:px-6"><h2 class="m-0 text-lg font-bold text-slate-900">Recent activity</h2></header>
        <div class="vendor-directory-scroll">
            <table class="vendor-directory-table">
                <thead><tr><th>Action</th><th>Description</th><th>Staff</th><th>Time</th></tr></thead>
                <tbody>
                    @forelse ($recentActivity as $activity)
                        <tr><td><span class="vendor-status-pill active">{{ ucfirst(str_replace('_', ' ', $activity->action)) }}</span></td><td>{{ $activity->description }}</td><td>{{ $activity->user?->name ?: 'System' }}</td><td>{{ $activity->created_at->format('M d, Y H:i') }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center">No administrative activity has been recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="vendor-directory-footer">{{ $recentActivity->links() }}</div>
    </section>
</x-layouts.admin>
