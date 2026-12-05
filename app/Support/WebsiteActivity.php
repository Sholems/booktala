<?php

namespace App\Support;

use Illuminate\Routing\Route;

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
