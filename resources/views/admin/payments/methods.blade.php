<x-layouts.admin title="Payment Methods" active="payments">
    {{-- Page heading with the Save Changes button (it submits the form below). --}}
    <section class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div class="page-heading mb-0">
            <h1>Payment Methods</h1>
            <p>Configure the official E-Wallet receiving account, QR code, and mobile number for vendor rent payments.</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <button class="app-btn-primary" type="submit" form="payment-methods-form">Save Changes</button>
        </div>
    </section>

    {{-- Success message after saving. --}}
    @if (session('success'))
        <div class="success-alert" role="status">{{ session('success') }}</div>
    @endif

    {{-- Validation errors. --}}
    @if ($errors->any())
        <div class="form-alert" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Settings form; enctype allows the QR image upload. --}}
    <form id="payment-methods-form" method="POST" action="{{ route('payment-methods.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="mb-5 grid gap-4 lg:grid-cols-2">
            {{-- One card per payment channel (currently only E-Wallet). --}}
            @foreach ($channels as $provider => $channel)
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    {{-- Card header: channel name and the Enabled/Disabled switch. --}}
                    <header class="mb-4 flex items-start justify-between border-b border-slate-200 pb-4">
                        <div class="flex items-center gap-3">
                            <span class="grid size-10 place-items-center rounded-lg bg-emerald-50 text-lg font-bold text-emerald-700">
                                ₱
                            </span>
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">{{ $provider }}</h2>
                                <p class="text-xs text-slate-500">
                                    Instant e-wallet &amp; QR Ph receiving channel
                                </p>
                            </div>
                        </div>

                        {{-- The hidden "0" is sent when the switch is off, so the channel is saved as disabled. --}}
                        <label class="inline-flex cursor-pointer items-center gap-2" aria-label="Enable {{ $provider }}">
                            <span class="text-xs font-semibold text-slate-600" data-channel-state="{{ $provider }}">
                                {{ $channel->is_enabled ? 'Enabled' : 'Disabled' }}
                            </span>
                            <input type="hidden" name="channels[{{ $provider }}][enabled]" value="0">
                            <input
                                class="peer sr-only"
                                type="checkbox"
                                name="channels[{{ $provider }}][enabled]"
                                value="1"
                                @checked(old("channels.{$provider}.enabled", $channel->is_enabled))
                                data-channel-toggle="{{ $provider }}"
                            >
                            <span class="relative h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-emerald-700 after:absolute after:left-1 after:top-1 after:size-4 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-5"></span>
                        </label>
                    </header>

                    <div class="grid gap-4 sm:grid-cols-[160px_1fr]">
                        {{-- QR column: preview, account details and the Upload QR button. --}}
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-center">
                            {{-- QR preview, or a placeholder when none is uploaded; resources/js/app.js swaps in a new image right away. --}}
                            <div class="mb-2 grid aspect-square place-items-center overflow-hidden rounded-md border border-slate-200 bg-white">
                                <img
                                    class="{{ $channel->qr_path ? '' : 'hidden' }} h-full w-full object-contain"
                                    src="{{ $channel->qrUrl() ?? '' }}"
                                    alt="{{ $provider }} receiving QR code"
                                    data-qr-preview="{{ $provider }}"
                                >
                                <span class="px-3 text-xs text-slate-400 {{ $channel->qr_path ? 'hidden' : '' }}" data-qr-placeholder="{{ $provider }}">
                                    Upload a QR code to show it here
                                </span>
                            </div>

                            {{-- Account name and number, updated live as the admin types. --}}
                            <p class="truncate text-xs font-semibold text-slate-700" data-preview-account="{{ $provider }}">
                                {{ $channel->account_name ?: 'Account name' }}
                            </p>
                            <p class="truncate text-xs text-blue-700" data-preview-number="{{ $provider }}">
                                {{ $channel->receiving_number ?: 'Receiving number' }}
                            </p>

                            {{-- Upload QR button (the file input itself is hidden). --}}
                            <label class="mt-2 inline-flex cursor-pointer items-center rounded border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                Upload QR
                                <input
                                    class="sr-only"
                                    type="file"
                                    name="channels[{{ $provider }}][qr]"
                                    accept="image/png,image/jpeg,image/webp"
                                    data-qr-upload="{{ $provider }}"
                                >
                            </label>

                            {{-- Note that a QR is already saved. --}}
                            @if ($channel->qr_path)
                                <span class="mt-1 block text-[10px] text-slate-500">Current QR saved</span>
                            @endif
                        </div>

                        {{-- Account details vendors see when paying. --}}
                        <div class="space-y-3">
                            {{-- Account or merchant name. --}}
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700" for="{{ strtolower($provider) }}-account">
                                    Account / Merchant Name
                                </label>
                                <input
                                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    id="{{ strtolower($provider) }}-account"
                                    name="channels[{{ $provider }}][account_name]"
                                    value="{{ old("channels.{$provider}.account_name", $channel->account_name) }}"
                                    placeholder="StallTrack Public Market"
                                    data-account-input="{{ $provider }}"
                                >
                            </div>

                            {{-- Receiving number. --}}
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700" for="{{ strtolower($provider) }}-number">
                                    {{ $provider }} Receiving Number
                                </label>
                                <input
                                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    id="{{ strtolower($provider) }}-number"
                                    name="channels[{{ $provider }}][receiving_number]"
                                    value="{{ old("channels.{$provider}.receiving_number", $channel->receiving_number) }}"
                                    placeholder="+63 917 884 2100"
                                    data-number-input="{{ $provider }}"
                                >
                            </div>

                            {{-- Payment instructions shown to vendors. --}}
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-slate-700" for="{{ strtolower($provider) }}-instructions">
                                    Vendor Payment Instructions
                                </label>
                                <textarea
                                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    id="{{ strtolower($provider) }}-instructions"
                                    name="channels[{{ $provider }}][instructions]"
                                    rows="2"
                                    placeholder="Include your Stall No. and Vendor ID in the payment reference note."
                                >{{ old("channels.{$provider}.instructions", $channel->instructions) }}</textarea>
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </form>

    {{-- Preview of the channels vendors can currently pay with. --}}
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <header class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Active Vendor Checkout Channel</h2>
                <p class="text-xs text-slate-500">Preview of the enabled receiving account shown to vendors when paying rent bills.</p>
            </div>
        </header>

        <div class="grid gap-3 sm:grid-cols-2">
            {{-- One card per enabled channel, with a Copy Number button. --}}
            @foreach ($channels as $provider => $channel)
                <article
                    class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3"
                    data-channel-preview-card="{{ $provider }}"
                    @if (!$channel->is_enabled) hidden @endif
                >
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-800">
                            {{ $provider }}
                        </p>
                        <p class="truncate text-xs text-slate-500">
                            <span data-preview-account="{{ $provider }}">{{ $channel->account_name ?: 'Account name' }}</span>
                            ·
                            <span data-preview-number="{{ $provider }}">{{ $channel->receiving_number ?: 'Receiving number' }}</span>
                        </p>
                    </div>

                    <button class="outline-button min-h-9 px-3 text-xs" type="button" data-copy-number="{{ $provider }}">
                        Copy Number
                    </button>
                </article>
            @endforeach
        </div>
    </section>
</x-layouts.admin>
