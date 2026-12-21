<x-layouts.auth title="Set up your password">
    <main class="w-full max-w-[460px] rounded-2xl border border-[#dce8e2] bg-white px-6 py-9 shadow-[0_24px_80px_rgba(13,49,36,.12)] sm:px-10">
        {{-- Heading showing which account is being set up. --}}
        <p class="mt-2 text-xs font-bold uppercase tracking-[.16em] text-[#087b59]">Vendor account setup</p>
        <h1 class="mt-2 text-3xl font-semibold tracking-[-.04em] text-[#172b24]">Create your password</h1>
        <p class="mt-2 text-sm leading-6 text-[#718078]">Set a password for <strong>{{ $email }}</strong> to finish setting up your StallTrack account.</p>

        {{-- Error message, if any. --}}
        @if ($errors->any())
            <div class="mt-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>
        @endif

        {{-- New password form. --}}
        <form method="POST" action="{{ route('vendor.password.setup.store') }}" class="mt-7 grid gap-5">
            @csrf
            <label class="grid gap-2 text-sm font-semibold text-[#34463d]" for="password">New password
                <input class="h-12 w-full rounded-lg border border-[#d7e2dc] bg-[#fbfdfc] px-4 text-sm font-normal text-[#23352c] outline-none transition focus:border-[#087b59] focus:bg-white focus:ring-4 focus:ring-[#087b59]/10" id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required autofocus>
            </label>
            <label class="grid gap-2 text-sm font-semibold text-[#34463d]" for="password_confirmation">Confirm password
                <input class="h-12 w-full rounded-lg border border-[#d7e2dc] bg-[#fbfdfc] px-4 text-sm font-normal text-[#23352c] outline-none transition focus:border-[#087b59] focus:bg-white focus:ring-4 focus:ring-[#087b59]/10" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required>
            </label>
            <p class="-mt-2 text-xs text-[#718078]">Use at least 12 characters.</p>
            <button class="flex h-12 w-full cursor-pointer items-center justify-center rounded-lg border-0 bg-[#087b59] text-sm font-semibold text-white shadow-sm transition hover:bg-[#066749] focus:outline-none focus:ring-4 focus:ring-[#087b59]/20" type="submit">Create password and continue</button>
        </form>
    </main>
</x-layouts.auth>
