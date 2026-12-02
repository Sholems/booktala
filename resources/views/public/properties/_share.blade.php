<div class="mt-4" data-property-share>
    <div class="flex flex-wrap items-center gap-2">
        <span class="mr-1 text-sm font-medium text-gray-700">Share this property</span>
        <a href="https://wa.me/?text={{ rawurlencode($property->title . ' ' . $canonicalUrl) }}" target="_blank" rel="noopener noreferrer"
            class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700 hover:bg-gray-100">
            <i class="fab fa-whatsapp text-emerald-700" aria-hidden="true"></i> WhatsApp
        </a>
        <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($canonicalUrl) }}" target="_blank" rel="noopener noreferrer"
            class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700 hover:bg-gray-100">
            <i class="fab fa-facebook-f text-blue-700" aria-hidden="true"></i> Facebook
        </a>
        <button type="button" data-copy-link data-url="{{ $canonicalUrl }}" hidden
            class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700 hover:bg-gray-100">
            <i class="fas fa-link" aria-hidden="true"></i> Copy link
        </button>
    </div>
    <input type="url" value="{{ $canonicalUrl }}" readonly hidden data-share-url aria-label="Property link"
        class="mt-2 w-full max-w-md rounded-lg border border-gray-300 px-3 py-2 text-sm">
    <p data-share-status role="status" class="text-sm text-gray-600"></p>
</div>

@push('scripts')
<script>
    (() => {
        const share = document.querySelector('[data-property-share]');
        const button = share.querySelector('[data-copy-link]');
        const field = share.querySelector('[data-share-url]');
        const status = share.querySelector('[data-share-status]');

        button.hidden = false;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.url);
                field.hidden = true;
                status.textContent = 'Link copied.';
            } catch {
                field.hidden = false;
                field.focus();
                field.select();
                status.textContent = 'Copy the selected link to share.';
            }
        });
    })();
</script>
@endpush
