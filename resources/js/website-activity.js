function sourceCategory() {
    if (!document.referrer) return 'direct';

    const host = new URL(document.referrer).hostname;
    if (host.replace(/^www\./, '') === location.hostname.replace(/^www\./, '')) return 'internal';

    const matches = (domain) => host === domain || host.endsWith('.' + domain);
    if (['google.com', 'google.com.ng', 'bing.com', 'duckduckgo.com', 'search.yahoo.com', 'yahoo.com', 'ecosia.org'].some(matches)) return 'search';
    if (['facebook.com', 'instagram.com', 'whatsapp.com', 'wa.me', 'x.com', 't.co', 'tiktok.com', 'linkedin.com', 'youtube.com'].some(matches)) return 'social';

    return 'referral';
}

// UTM tags on the landing link are kept for the rest of the visit (this tab
// only), so later pages and the booking are credited to the same campaign.
function campaignTags() {
    const keys = ['utm_source', 'utm_medium', 'utm_campaign'];
    const params = new URLSearchParams(location.search);
    try {
        if (keys.some((key) => params.get(key))) {
            const tags = Object.fromEntries(keys.map((key) => [key, (params.get(key) || '').slice(0, 100)]));
            sessionStorage.setItem('booktala-campaign', JSON.stringify(tags));
            return tags;
        }
        return JSON.parse(sessionStorage.getItem('booktala-campaign') || 'null') || {};
    } catch {
        return {};
    }
}

const { websiteActivity: endpoint, activityToken: token } = document.body.dataset;

if (endpoint && token && navigator.globalPrivacyControl !== true && navigator.doNotTrack !== '1') {
    const source = sourceCategory();
    const screen = matchMedia('(max-width: 767px)').matches ? 'compact' : 'wide';
    const campaign = campaignTags();

    const track = (event) => {
        const data = new URLSearchParams({ event, source, screen, ...campaign, _token: token });
        if (!navigator.sendBeacon?.(endpoint, data)) {
            fetch(endpoint, { method: 'POST', body: data, keepalive: true }).catch(() => {});
        }
    };

    const trackView = () => track('view');
    if (document.prerendering) {
        document.addEventListener('prerenderingchange', trackView, { once: true });
    } else {
        trackView();
    }

    document.addEventListener('click', (event) => {
        const control = event.target.closest('[data-activity-click]');
        if (control) track(control.dataset.activityClick);
    });

    document.addEventListener('submit', (event) => {
        if (event.target.matches('[data-activity-search]')) track('search');
    });

    window.addEventListener('booktala:dates-selected', () => track('dates'));
}
