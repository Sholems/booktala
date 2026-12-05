<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\WebsiteActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class WebsiteActivityController extends Controller
{
    public function store(Request $request): Response
    {
        if ($request->header('Sec-GPC') === '1' || $request->header('DNT') === '1' || WebsiteActivity::isBot($request->userAgent())) {
            return response()->noContent();
        }

        $data = $request->validate([
            'event' => ['required', 'string', Rule::in(['view', ...array_keys(WebsiteActivity::ACTIONS)])],
            'source' => ['required', 'string', Rule::in(array_keys(WebsiteActivity::SOURCES))],
            'screen' => ['required', 'string', Rule::in(array_keys(WebsiteActivity::SCREENS))],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:100'],
        ]);

        $event = $data['event'];
        $page = $request->query('page');
        $pageRoute = $request->query('page_route');
        abort_unless(is_string($page) && str_starts_with($page, '/') && strlen($page) <= 240, 422);
        $allowedRoutes = WebsiteActivity::ACTIONS[$event][1] ?? [];
        abort_unless($allowedRoutes === [] || in_array($pageRoute, $allowedRoutes, true), 422);

        // Each visitor counts once a day per page and action, so reloads and
        // repeated clicks cannot inflate the figures.
        $visitor = WebsiteActivity::visitorId($request);
        $today = today()->toDateString();

        if (WebsiteActivity::firstToday($visitor, 'visit')) {
            DB::table('website_visitors_daily')->upsert(
                [['day' => $today, 'visitors' => 1]],
                ['day'],
                ['visitors' => DB::raw('website_visitors_daily.visitors + 1')],
            );
        }

        if (WebsiteActivity::firstToday($visitor, "{$event}|{$page}")) {
            DB::table('website_activity_daily')->upsert(
                [[
                    'day' => $today,
                    'page' => $page,
                    'event' => $event,
                    'source' => $data['source'],
                    'screen' => $data['screen'],
                    'total' => 1,
                ]],
                ['day', 'page', 'event', 'source', 'screen'],
                ['total' => DB::raw('website_activity_daily.total + 1')],
            );
        }

        // Remember the campaign for this visit, so a booking made later in the
        // same session is credited to it.
        $campaign = WebsiteActivity::campaign($data);
        if ($campaign !== null) {
            $request->session()->put('website_campaign', $campaign);

            if ($event === 'view' && WebsiteActivity::firstToday($visitor, 'campaign|'.implode('|', $campaign))) {
                WebsiteActivity::countCampaign($campaign, 'visit');
            }
        }

        return response()->noContent();
    }
}
