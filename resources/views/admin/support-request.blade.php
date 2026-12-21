<x-layouts.admin title="Support request" active="notifications">
    <div class="mx-auto grid max-w-3xl gap-5">
        {{-- Success message after replying. --}}
        @if (session('success'))
            <p role="status" class="rounded-md bg-emerald-50 p-4 text-emerald-800">{{ session('success') }}</p>
        @endif
        {{-- Request details and the full conversation. --}}
        <section class="grid gap-3 rounded-md border border-slate-200 bg-white p-6">
            <p class="text-sm text-emerald-700">{{ $supportRequest->topic }} · {{ $supportRequest->status }}</p>
            <h1 class="break-words text-2xl font-bold">{{ $supportRequest->subject }}</h1>
            <p class="text-sm text-slate-500">{{ $supportRequest->vendor->name }} · Stall {{ $supportRequest->vendor->stall_number ?: 'unassigned' }} · {{ $supportRequest->created_at->format('M d, Y') }}</p>
            <div class="mt-2 grid gap-3">
                {{-- Messages, styled differently for vendor and staff. --}}
                @foreach ($supportRequest->messages as $message)
                    <div @class([
                        'max-w-[90%] rounded-md p-3 text-sm',
                        'ml-auto bg-emerald-50 text-emerald-950' => $message->sender_role === 'admin',
                        'bg-slate-50 text-slate-700' => $message->sender_role !== 'admin',
                    ])>
                        <strong class="block text-slate-900">{{ $message->sender_role === 'admin' ? 'You' : $message->sender_name }}</strong>
                        <p class="mt-1 whitespace-pre-wrap break-words">{{ $message->body }}</p>
                        <p class="mt-2 text-xs text-slate-500">{{ $message->created_at->format('M d, Y g:i A') }}</p>
                    </div>
                @endforeach
            </div>
        </section>
        {{-- Reply form, which also updates the request status. --}}
        <form method="POST" action="{{ route('admin.support.update', $supportRequest) }}" class="grid gap-4 rounded-md border border-slate-200 bg-white p-6">
            @csrf
            @method('PATCH')
            <h2 class="text-lg font-bold">Reply to vendor</h2>
            <p class="text-sm text-slate-500">Your message appears in this conversation and the vendor is notified.</p>
            <label for="message" class="font-semibold">Message</label>
            <textarea id="message" name="message" rows="6" maxlength="5000" required class="rounded-md border border-slate-300 p-3">{{ old('message') }}</textarea>
            @error('message')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <label for="status" class="font-semibold">Status</label>
            <select id="status" name="status" required class="rounded-md border border-slate-300 p-3">
                @foreach (['Open', 'In progress', 'Resolved'] as $status)
                    <option value="{{ $status }}" @selected(old('status', $supportRequest->status) === $status)>{{ $status }}</option>
                @endforeach
            </select>
            @error('status')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <button type="submit" class="w-fit rounded-md bg-[#087e69] px-5 py-3 font-semibold text-white">Send reply &amp; update status</button>
        </form>
    </div>
</x-layouts.admin>
