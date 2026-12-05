<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WebsiteActivity
{
    public const SOURCES = [
        'direct' => 'Direct or unknown',
        'internal' => 'Another BookTala page',
        'search' => 'Search engine',
        'social' => 'Social or messaging',
        'referral' => 'Another website',
    ];

    public const SCREENS = ['compact' => 'Phone-width', 'wide' => 'Wider screen'];

    public const ACTIONS = [
        'search' => ['Stay searches', ['home', 'properties.index']],
        'share' => ['Share actions', ['properties.show']],
        'dates' => ['Date selections', ['properties.show']],
        'contact' => ['Contact clicks', []],
    ];

    /** Crawlers, link previews, monitors and scripts: they never count as visits. */
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|archiver|facebookexternalhit|embedly|preview|whatsapp|telegram|discord|skype|headless|lighthouse|pagespeed|pingdom|uptime|monitor|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|httpclient|guzzle|scrapy|phantom|selenium|puppeteer|playwright/i';

    public static function isBot(?string $userAgent): bool
    {
        return blank($userAgent) || preg_match(self::BOT_PATTERN, $userAgent) === 1;
    }

    /**
     * An anonymous visitor id for today only: a keyed hash of IP address and
     * browser, keyed with the app key and the date. It is never stored in the
     * database, cannot be reversed, and changes every day.
     */
    public static function visitorId(Request $request): string
    {
        return hash_hmac('sha256', $request->ip().'|'.$request->userAgent(), config('app.key').'|'.today()->toDateString());
    }

    /** True the first time this visitor does this thing today. */
    public static function firstToday(string $visitor, string $what): bool
    {
        return Cache::add('website-activity:'.hash('sha256', $visitor.'|'.$what), true, now()->endOfDay());
    }

    /**
     * UTM tags from a link, tidied: lower case, letters, digits and . _ - only.
     * Returns null when the link carried no campaign tags.
     *
     * @return array{utm_source: string, utm_medium: string, utm_campaign: string}|null
     */
    public static function campaign(array $input): ?array
    {
        $clean = fn ($value) => is_string($value)
            ? substr(trim(preg_replace('/[^a-z0-9._-]+/', '-', strtolower($value)), '-'), 0, 60)
            : '';

        $campaign = [
            'utm_source' => $clean($input['utm_source'] ?? null),
            'utm_medium' => $clean($input['utm_medium'] ?? null),
            'utm_campaign' => $clean($input['utm_campaign'] ?? null),
        ];

        return implode('', $campaign) === '' ? null : $campaign;
    }

    /** Add one to today's tally for a campaign. */
    public static function countCampaign(array $campaign, string $event): void
    {
        DB::table('website_campaign_daily')->upsert(
            [['day' => today()->toDateString(), 'event' => $event, 'total' => 1] + $campaign],
            ['day', 'utm_source', 'utm_medium', 'utm_campaign', 'event'],
            ['total' => DB::raw('website_campaign_daily.total + 1')],
        );
    }

    /** Credit a website booking to the campaign that brought this visitor, if any. */
    public static function countBooking(Request $request): void
    {
        $campaign = self::campaign((array) $request->session()->get('website_campaign', []));
        if ($campaign !== null) {
            self::countCampaign($campaign, 'booking');
        }
    }

    public static function publicPath(?Route $route): ?string
    {
        $name = $route?->getName();
        if (in_array($name, ['home', 'properties.index', 'blog.index', 'pages.about', 'pages.contact', 'pages.faq', 'pages.terms', 'pages.privacy', 'pages.cancellation', 'affiliate.landing'], true)) {
            return route($name, absolute: false);
        }

        if (! in_array($name, ['properties.show', 'booking.show', 'blog.show', 'pages.show'], true)) {
            return null;
        }

        $slug = $route->parameter('slug');

        if (! is_string($slug) || ! preg_match('/\A[a-z0-9_-]{1,191}\z/i', $slug)) {
            return null;
        }

        return route($name, ['slug' => $slug], absolute: false);
    }
}
