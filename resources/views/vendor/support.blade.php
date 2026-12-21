<x-layouts.vendor title="Help & Support" active="support">
    <div class="mx-auto max-w-[1180px] px-4 py-6 sm:px-5 sm:py-8 md:px-8 md:py-10">
        <p class="m-0 text-[10px] font-semibold uppercase tracking-[.12em] text-emerald-700">Vendor portal</p>
        {{-- Page heading. --}}
        <h1 class="mt-2 text-[28px] font-bold tracking-[-.03em] text-slate-900">Help & Support</h1>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">Start a conversation with Market Administration and reply in the message thread until your concern is resolved.</p>

        {{-- Success message. --}}
        @if (session('success'))
            <div class="mt-5 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
        @endif

        <div class="mt-7 grid items-start gap-6 lg:grid-cols-2">
            {{-- Form to start a new support conversation. --}}
            <section class="rounded-md border border-slate-200 bg-white p-4 sm:p-6">
                <h2 class="text-lg font-bold text-slate-900">Start a conversation</h2>
                <p class="mt-1 text-sm leading-5 text-slate-500">Describe what you need help with. Please do not include passwords or bank details.</p>

                <form class="mt-6 grid gap-4" method="POST" action="{{ route('vendor.support.store') }}">
                    @csrf
                    <label class="grid gap-2 text-sm font-semibold text-slate-700" for="topic">
                        Topic
                        <select class="min-h-10 rounded-md border border-slate-300 bg-white px-3 text-sm font-normal text-slate-800 focus:border-emerald-700 focus:outline-none focus:ring-1 focus:ring-emerald-700" id="topic" name="topic" required>
                            <option value="">Choose a topic</option>
                            @foreach (['Billing & payments', 'Stall & lease', 'Account access', 'Technical issue', 'Other'] as $topic)
                                <option value="{{ $topic }}" @selected(old('topic') === $topic)>{{ $topic }}</option>
                            @endforeach
                        </select>
                        @error('topic')<span class="text-xs font-normal text-rose-600">{{ $message }}</span>@enderror
                    </label>

                    <label class="grid gap-2 text-sm font-semibold text-slate-700" for="subject">
                        Subject
                        <input class="min-h-10 rounded-md border border-slate-300 px-3 text-sm font-normal text-slate-800 placeholder:text-slate-400 focus:border-emerald-700 focus:outline-none focus:ring-1 focus:ring-emerald-700" id="subject" name="subject" placeholder="Briefly describe your issue" value="{{ old('subject') }}" maxlength="150" required>
                        @error('subject')<span class="text-xs font-normal text-rose-600">{{ $message }}</span>@enderror
                    </label>

                    <label class="grid gap-2 text-sm font-semibold text-slate-700" for="message">
                        Message
                        <textarea class="min-h-32 rounded-md border border-slate-300 px-3 py-2 text-sm font-normal text-slate-800 placeholder:text-slate-400 focus:border-emerald-700 focus:outline-none focus:ring-1 focus:ring-emerald-700" id="message" name="message" placeholder="Include the details the admin will need to help you." maxlength="5000" required>{{ old('message') }}</textarea>
                        @error('message')<span class="text-xs font-normal text-rose-600">{{ $message }}</span>@enderror
                    </label>

                    <button class="w-full rounded-md bg-[#087e69] px-5 py-3 text-sm font-semibold text-white transition hover:bg-[#066b59] sm:w-fit" type="submit">Send message</button>
                </form>
            </section>

            {{-- The vendor's conversations. --}}
            <section class="overflow-hidden rounded-md border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-6 py-5">
                    <h2 class="text-lg font-bold text-slate-900">Your conversations</h2>
                    <p class="mt-1 text-sm text-slate-500">Read and reply to messages from Market Administration.</p>
                </div>

                <div class="p-4 sm:p-6">
                    @forelse ($supportRequests as $supportRequest)
                        {{-- One conversation: subject, status and messages. --}}
                        <article class="border-b border-slate-200 py-4 first:pt-0 last:border-b-0 last:pb-0">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ $supportRequest->topic }}</p>
                                    <h3 class="mt-1 font-semibold text-slate-900">{{ $supportRequest->subject }}</h3>
                                </div>
                                <span @class([
                                    'rounded px-2 py-1 text-xs font-semibold',
                                    'bg-emerald-100 text-emerald-700' => $supportRequest->status === 'Resolved',
                                    'bg-amber-100 text-amber-700' => $supportRequest->status !== 'Resolved',
                                ])>{{ $supportRequest->status }}</span>
                            </div>
                            <div class="mt-4 grid gap-3">
                                {{-- Messages, styled differently for vendor and staff. --}}
                                @foreach ($supportRequest->messages as $message)
                                    <div @class([
                                        'max-w-[90%] rounded-md p-3 text-sm',
                                        'ml-auto bg-emerald-50 text-emerald-950' => $message->sender_role === 'vendor',
                                        'bg-slate-50 text-slate-700' => $message->sender_role !== 'vendor',
                                    ])>
                                        <strong class="block text-slate-900">{{ $message->sender_role === 'vendor' ? 'You' : 'Market Administration' }}</strong>
                                        <p class="mt-1 whitespace-pre-wrap break-words">{{ $message->body }}</p>
                                        <p class="mt-2 text-xs text-slate-500">{{ $message->created_at->format('M d, Y g:i A') }}</p>
                                    </div>
                                @endforeach
                            </div>

                            {{-- Reply form for this conversation. --}}
                            <form class="mt-4 grid gap-2" method="POST" action="{{ route('vendor.support.reply', $supportRequest) }}">
                                @csrf
                                <label class="text-sm font-semibold text-slate-700" for="message-{{ $supportRequest->id }}">Reply</label>
                                <textarea class="min-h-24 rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-800 placeholder:text-slate-400 focus:border-emerald-700 focus:outline-none focus:ring-1 focus:ring-emerald-700" id="message-{{ $supportRequest->id }}" name="message" placeholder="Write a reply to Market Administration" maxlength="5000" required></textarea>
                                @error('message')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                                <button class="w-full rounded-md border border-[#087e69] px-4 py-2 text-sm font-semibold text-[#087e69] transition hover:bg-emerald-50 sm:w-fit" type="submit">Send reply</button>
                            </form>
                        </article>
                    {{-- Message when there are no conversations. --}}
                    @empty
                        <div class="py-7 text-center">
                            <h3 class="font-semibold text-slate-900">No support requests yet</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-500">Conversations you start will appear here.</p>
                        </div>
                    @endforelse
                </div>

                {{-- Page links. --}}
                @if ($supportRequests instanceof \Illuminate\Pagination\LengthAwarePaginator)
                    <div class="border-t border-slate-200 px-6 py-4">{{ $supportRequests->links() }}</div>
                @endif
            </section>
        </div>
    </div>
</x-layouts.vendor>
