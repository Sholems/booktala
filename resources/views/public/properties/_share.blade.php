<div class="mt-4" data-property-share>
    <div class="flex flex-wrap items-center gap-2">
        <span class="w-full text-sm font-medium text-gray-700 sm:mr-1 sm:w-auto">Share this property</span>
        <a href="https://wa.me/?text={{ rawurlencode($property->title . ' ' . $canonicalUrl) }}" target="_blank" rel="noopener noreferrer" data-activity-click="share"
            class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-2 text-sm text-gray-700 hover:bg-gray-100">
            <i class="fab fa-whatsapp text-emerald-700" aria-hidden="true"></i> WhatsApp
        </a>
        <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($canonicalUrl) }}" target="_blank" rel="noopener noreferrer" data-activity-click="share"
            class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-2 text-sm text-gray-700 hover:bg-gray-100">
            <i class="fab fa-facebook-f text-blue-700" aria-hidden="true"></i> Facebook
        </a>
        <button type="button" data-copy-link data-url="{{ $canonicalUrl }}" data-activity-click="share" hidden
            class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-2 text-sm text-gray-700 hover:bg-gray-100">
            <i class="fas fa-link" aria-hidden="true"></i> Copy link
        </button>
    </div>
    <input type="url" value="{{ $canonicalUrl }}" readonly hidden data-share-url aria-label="Property link"
        class="mt-2 w-full max-w-md rounded-lg border border-gray-300 px-3 py-2 text-sm">
    @if (in_array(parse_url($canonicalUrl, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true))
        <p class="mt-2 text-sm text-gray-600">Social previews require the published property link. This address works only on this computer.</p>
    @endif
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
