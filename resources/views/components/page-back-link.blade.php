@props(['href', 'label'])

{{-- Shared "Back to ..." link shown at the top of sub-pages. --}}
<div class="mb-4 flex justify-start">
    <a class="inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-emerald-700 no-underline hover:text-emerald-900"
        href="{{ $href }}"
        aria-label="{{ $label }}">
        <span aria-hidden="true">&larr;</span>
        {{ $label }}
    </a>
</div>
