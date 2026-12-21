<x-layouts.vendor title="Notifications" active="notifications">
    {{-- Vendor's notification list. --}}
    <section class="mx-auto flex max-w-4xl flex-col gap-4 p-4 sm:p-5 md:p-8">
        <h1 class="text-2xl font-bold">Your notifications</h1>
        <p class="text-sm text-slate-500">Rent bills, reminders, and messages from Market Administration.</p>
        {{-- One card per notification. --}}
        @forelse ($notifications as $notification)
            <article class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="break-words font-bold">{{ $notification->data['title'] }}</h2>
                    <span class="text-xs {{ $notification->read_at ? 'text-slate-500' : 'font-semibold text-emerald-700' }}">{{ $notification->read_at ? 'Read' : 'Unread' }} &middot; {{ $notification->created_at->format('M d, Y H:i') }} UTC</span>
                </div>
                {{-- The details shown depend on the notification type: support reply, payment submitted, verified, rejected, collected, reversed, or a bill. --}}
                @if (isset($notification->data['support_request_id']))
                    <p class="mt-2 text-sm text-slate-600">{{ $notification->data['subject'] }}</p>
                @elseif (($notification->data['kind'] ?? null) === 'e_wallet_payment_submitted')
                    <p class="mt-2 font-semibold text-amber-700">Payment being verified: PHP {{ number_format((float) $notification->data['amount'], 2) }} via {{ $notification->data['payment_method'] }}</p>
                    <p class="mt-1 text-sm text-slate-500">Your payment was submitted to Market Administration for review.</p>
                @elseif (($notification->data['kind'] ?? null) === 'e_wallet_payment_verified')
                    <p class="mt-2 font-semibold text-emerald-700">Payment successful: PHP {{ number_format((float) $notification->data['amount'], 2) }} via {{ $notification->data['payment_method'] }}</p>
                    <p class="mt-1 text-sm text-slate-500">Your payment was verified by Market Administration.</p>
                @elseif (($notification->data['kind'] ?? null) === 'e_wallet_payment_rejected')
                    <p class="mt-2 font-semibold text-rose-700">Payment needs correction: PHP {{ number_format((float) $notification->data['amount'], 2) }} via {{ $notification->data['payment_method'] }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ $notification->data['reason'] }}</p>
                @elseif (($notification->data['kind'] ?? null) === 'collection_recorded')
                    <p class="mt-2">Stall {{ $notification->data['stall_number'] }} &middot; {{ $notification->data['period'] }}</p>
                    <p class="mt-2 font-semibold text-emerald-700">Payment received: PHP {{ number_format((float) $notification->data['amount_paid'], 2) }} via {{ $notification->data['method'] }}</p>
                    <p class="mt-1 text-sm text-slate-500">Remaining balance: PHP {{ number_format((float) $notification->data['balance'], 2) }}</p>
                @elseif (($notification->data['kind'] ?? null) === 'payment_reversed')
                    <p class="mt-2">{{ $notification->data['period'] }} &middot; Ref. {{ $notification->data['stalltrack_reference'] ?? $notification->data['receipt_number'] }}</p>
                    <p class="mt-2 font-semibold text-rose-700">Payment reversed: PHP {{ number_format((float) $notification->data['amount'], 2) }}</p>
                    @if ($notification->data['reason'])<p class="mt-1 text-sm text-slate-500">Reason: {{ $notification->data['reason'] }}</p>@endif
                    <p class="mt-1 text-sm text-slate-500">Remaining balance: PHP {{ number_format((float) $notification->data['balance'], 2) }}</p>
                @else
                    <p class="mt-2">Stall {{ $notification->data['stall_number'] }} &middot; {{ $notification->data['period'] }}</p>
                    <p class="mt-2 font-semibold">Amount to pay when sent: PHP {{ number_format((float) $notification->data['balance'], 2) }} &middot; Due {{ $notification->data['due_date'] }}</p>
                @endif

                {{-- Open button: marks it read and goes to the related page. --}}
                <form method="POST" action="{{ route('vendor.notifications.read', $notification->id) }}" class="mt-4">
                    @csrf
                    <button type="submit" class="rounded-md bg-[#087e69] px-4 py-2 text-sm font-semibold text-white">Open {{ isset($notification->data['support_request_id']) ? 'conversation' : (in_array($notification->data['kind'] ?? null, ['e_wallet_payment_submitted', 'e_wallet_payment_verified'], true) ? 'payment status' : 'bill') }}{{ $notification->read_at ? '' : ' & mark as read' }}</button>
                </form>
            </article>
        {{-- Message when there are no notifications. --}}
        @empty
            <p class="rounded-xl border border-slate-200 bg-white p-5">No notifications yet.</p>
        @endforelse
        {{-- Page links. --}}
        {{ $notifications->links() }}
    </section>
</x-layouts.vendor>
