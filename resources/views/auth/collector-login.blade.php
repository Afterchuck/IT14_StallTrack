<x-layouts.auth title="Collector sign in">
    <main class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-[0_24px_80px_rgba(13,49,36,.12)] sm:p-10">
        {{-- Logo. --}}
        <div class="mb-8 flex items-center gap-3">
            <span class="grid size-11 place-items-center rounded-xl bg-[#087b59] text-xl text-white">▣</span>
            <div><strong class="block text-lg text-[#172b24]">Stall<span class="text-emerald-700">Track</span></strong><span class="block text-xs text-slate-500">Collector workspace</span></div>
        </div>

        {{-- Heading. --}}
        <p class="text-xs font-bold uppercase tracking-[.16em] text-[#087b59]">Field collections</p>
        <h1 class="mt-2 text-3xl font-semibold tracking-tight text-[#172b24]">Collector sign in</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">Use your assigned collector account to access the collection dashboard.</p>

        {{-- Error message, if any. --}}
        @if ($errors->any())
            <div class="mt-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>
        @endif

        {{-- Collector sign-in form. --}}
        <form method="POST" action="{{ route('collector.login.store') }}" class="mt-8 grid gap-5">
            @csrf
            <label class="grid gap-2 text-sm font-semibold text-slate-700" for="email">Email address<input class="h-12 rounded-lg border border-slate-300 bg-slate-50 px-4 font-normal outline-none transition focus:border-emerald-700 focus:bg-white focus:ring-4 focus:ring-emerald-700/10" id="email" name="email" type="email" value="{{ old('email') }}" placeholder="collector@example.com" autocomplete="email" required autofocus></label>
            <label class="grid gap-2 text-sm font-semibold text-slate-700" for="password">Password<input class="h-12 rounded-lg border border-slate-300 bg-slate-50 px-4 font-normal outline-none transition focus:border-emerald-700 focus:bg-white focus:ring-4 focus:ring-emerald-700/10" id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required></label>
            <button class="h-12 rounded-lg border-0 bg-[#087b59] text-sm font-semibold text-white transition hover:bg-[#066749]" type="submit">Sign in to collector dashboard</button>
        </form>

        {{-- Help text and a link to the main sign-in page. --}}
        <p class="mt-7 text-center text-sm text-slate-500">Need access? Contact the market administrator.</p>
        <p class="mt-5 border-t border-slate-100 pt-5 text-center text-xs"><a class="font-semibold text-emerald-700 no-underline hover:underline" href="{{ route('login') }}">← General sign in</a></p>
    </main>
</x-layouts.auth>
