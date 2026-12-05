<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\WebsiteActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WebsiteActivityController extends Controller
{
    public function index(Request $request): View
    {
        $days = $request->integer('days', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $end = today()->toImmutable();
        $start = $end->subDays($days - 1);
        $selectedPage = $request->query('page');
        $selectedPage = is_string($selectedPage) && str_starts_with($selectedPage, '/') && strlen($selectedPage) <= 240 ? $selectedPage : null;

        $activity = DB::table('website_activity_daily')->whereBetween('day', [$start->toDateString(), $end->toDateString()]);
        if ($selectedPage !== null) {
            $activity->where('page', $selectedPage);
        }
        $views = (clone $activity)->where('event', 'view');

        $actionCounts = (clone $activity)->where('event', '!=', 'view')
            ->selectRaw('event, SUM(total) as count')->groupBy('event')->pluck('count', 'event');
        $dailyViews = (clone $views)->selectRaw('day, SUM(total) as count')
            ->groupBy('day')->orderByDesc('day')->pluck('count', 'day');
        $topPages = (clone $activity)
            ->selectRaw('page, SUM(CASE WHEN event = ? THEN total ELSE 0 END) as views, SUM(CASE WHEN event != ? THEN total ELSE 0 END) as actions', ['view', 'view'])
            ->groupBy('page')->orderByDesc('views')->orderBy('page')->limit(20)->get();
        $traffic = (clone $views)->selectRaw('source, screen, SUM(total) as count')->groupBy('source', 'screen')->get();

        return view('admin.reports.website-activity', [
            'days' => $days,
            'start' => $start,
            'end' => $end,
            'selectedPage' => $selectedPage,
            'pageViews' => $dailyViews->sum(),
            'checkoutViews' => (clone $views)->where('page', 'like', '/booking/%')->sum('total'),
            'actionCounts' => $actionCounts,
            'actionLabels' => array_map(fn ($action) => $action[0], WebsiteActivity::ACTIONS),
            'dailyViews' => $dailyViews,
            'topPages' => $topPages,
            'sources' => $traffic->groupBy('source')->map->sum('count'),
            'screens' => $traffic->groupBy('screen')->map->sum('count'),
            'sourceLabels' => WebsiteActivity::SOURCES,
            'screenLabels' => WebsiteActivity::SCREENS,
        ]);
    }
}
