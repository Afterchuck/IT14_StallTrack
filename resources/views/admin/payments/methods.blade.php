<x-layouts.admin title="Payment Methods" active="payments">
    <nav class="mb-2 text-xs text-slate-500" aria-label="Breadcrumb">
        <a class="text-slate-500" href="{{ route('payments') }}">Rent Collections</a>
        <span class="px-1">›</span>
        <span class="font-semibold text-emerald-700">Payment Methods</span>
    </nav>

    <section class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div class="page-heading mb-0">
            <h1>Payment Methods</h1>
            <p>Configure official GCash and Maya receiving accounts, QR codes, and mobile numbers for vendor rent payments.</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a class="outline-button" href="{{ route('payments') }}">← Back to Collections</a>
            <button class="app-btn-primary" type="submit" form="payment-methods-form">Save Changes</button>
        </div>
    </section>

    @if (session('success'))
        <div class="success-alert" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="form-alert" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="payment-methods-form" method="POST" action="{{ route('payment-methods.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="mb-5 grid gap-4 lg:grid-cols-2">
            @foreach ($channels as $provider => $channel)
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <header class="mb-4 flex items-start justify-between border-b border-slate-200 pb-4">
                        <div class="flex items-center gap-3">
                            <span class="grid size-10 place-items-center rounded-lg bg-emerald-50 text-lg font-bold text-emerald-700">
                                {{ $provider === 'GCash' ? '₱' : '▦' }}
                            </span>
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">{{ $provider }}</h2>
                                <p class="text-xs text-slate-500">
                                    {{ $provider === 'GCash' ? 'Instant e-wallet & QR Ph receiving channel' : 'Maya Business wallet & QR Ph terminal' }}
                                </p>
                            </div>
                        </div>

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
                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-center">
                            <div class="mb-2 grid aspect-square place-items-center overflow-hidden rounded-md border border-slate-200 bg-white">
                                <img
                                    class="{{ $channel->qr_path ? '' : 'hidden' }} h-full w-full object-contain"
                                    src="{{ $channel->qr_path ? Storage::disk('public')->url($channel->qr_path) : '' }}"
                                    alt="{{ $provider }} receiving QR code"
                                    data-qr-preview="{{ $provider }}"
                                >
                                <span class="px-3 text-xs text-slate-400 {{ $channel->qr_path ? 'hidden' : '' }}" data-qr-placeholder="{{ $provider }}">
                                    Upload a QR code to show it here
                                </span>
                            </div>

                            <p class="truncate text-xs font-semibold text-slate-700" data-preview-account="{{ $provider }}">
                                {{ $channel->account_name ?: 'Account name' }}
                            </p>
                            <p class="truncate text-xs text-blue-700" data-preview-number="{{ $provider }}">
                                {{ $channel->receiving_number ?: 'Receiving number' }}
                            </p>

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

                            @if ($channel->qr_path)
                                <span class="mt-1 block text-[10px] text-slate-500">Current QR saved</span>
                            @endif
                        </div>

                        <div class="space-y-3">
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

                            <label class="flex items-center gap-2 text-xs text-slate-600">
                                <input
                                    type="radio"
                                    name="default_channel"
                                    value="{{ $provider }}"
                                    @checked(old('default_channel', $channels->first(fn ($item) => $item->is_default)?->provider ?? 'GCash') === $provider)
                                >
                                Set as default checkout channel
                            </label>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </form>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <header class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Active Vendor Checkout Channels</h2>
                <p class="text-xs text-slate-500">Preview of enabled receiving accounts shown to vendors when paying rent bills.</p>
            </div>
            <span class="text-xs font-semibold text-slate-500">
                DEFAULT CHANNEL:
                <strong class="ml-1 text-emerald-700" data-default-preview>
                    {{ $channels->first(fn ($channel) => $channel->is_default)?->provider ?? 'GCash' }}
                </strong>
            </span>
        </header>

        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($channels as $provider => $channel)
                <article
                    class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3"
                    data-channel-preview-card="{{ $provider }}"
                    @if (!$channel->is_enabled) hidden @endif
                >
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-800">
                            {{ $provider }}
                            <span
                                class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] text-emerald-800"
                                @if (!$channel->is_default) hidden @endif
                                data-default-badge="{{ $provider }}"
                            >Default</span>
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
