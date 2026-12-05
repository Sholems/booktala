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
        if ($request->header('Sec-GPC') === '1' || $request->header('DNT') === '1') {
            return response()->noContent();
        }

        $data = $request->validate([
            'event' => ['required', 'string', Rule::in(['view', ...array_keys(WebsiteActivity::ACTIONS)])],
            'source' => ['required', 'string', Rule::in(array_keys(WebsiteActivity::SOURCES))],
            'screen' => ['required', 'string', Rule::in(array_keys(WebsiteActivity::SCREENS))],
        ]);

        $event = $data['event'];
        $page = $request->query('page');
        $pageRoute = $request->query('page_route');
        abort_unless(is_string($page) && str_starts_with($page, '/') && strlen($page) <= 240, 422);
        $allowedRoutes = WebsiteActivity::ACTIONS[$event][1] ?? [];
        abort_unless($allowedRoutes === [] || in_array($pageRoute, $allowedRoutes, true), 422);

        DB::table('website_activity_daily')->upsert(
            [[
                'day' => today()->toDateString(),
                'page' => $page,
                'event' => $event,
                'source' => $data['source'],
                'screen' => $data['screen'],
                'total' => 1,
            ]],
            ['day', 'page', 'event', 'source', 'screen'],
            ['total' => DB::raw('website_activity_daily.total + 1')],
        );

        return response()->noContent();
    }
}
