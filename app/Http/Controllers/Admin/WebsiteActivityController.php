<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Support\WebsiteActivity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WebsiteActivityController extends Controller
{
    public function index(Request $request): View
    {
        [$days, $start, $end, $selectedPage] = $this->period($request);

        $activity = $this->activity($start, $end, $selectedPage);
        $views = (clone $activity)->where('event', 'view');

        $actionCounts = (clone $activity)->where('event', '!=', 'view')
            ->selectRaw('event, SUM(total) as count')->groupBy('event')->pluck('count', 'event');
        $dailyViews = (clone $views)->selectRaw('day, SUM(total) as count')
            ->groupBy('day')->pluck('count', 'day')
            ->mapWithKeys(fn ($count, $day) => [substr((string) $day, 0, 10) => (int) $count]);
        $topPages = (clone $activity)
            ->selectRaw('page, SUM(CASE WHEN event = ? THEN total ELSE 0 END) as views, SUM(CASE WHEN event != ? THEN total ELSE 0 END) as actions', ['view', 'view'])
            ->groupBy('page')->orderByDesc('views')->orderBy('page')->limit(20)->get();
        $traffic = (clone $views)->selectRaw('source, screen, SUM(total) as count')->groupBy('source', 'screen')->get();
        $checkoutViews = (int) (clone $views)->where('page', 'like', '/booking/%')->sum('total');

        $visitors = (int) DB::table('website_visitors_daily')
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])->sum('visitors');

        // Website bookings come from the reservations themselves, not the browser,
        // so they are exact. Admins limited to some sites see only theirs.
        $bookings = Reservation::visibleTo($request->user())
            ->where('booking_source', 'public')
            ->whereBetween('created_at', [$start->startOfDay(), $end->endOfDay()]);
        $bookingCount = (clone $bookings)->count();
        $paidCount = (clone $bookings)->whereIn('payment_status', ['paid', 'partial'])->count();

        $campaigns = DB::table('website_campaign_daily')
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("utm_source, utm_medium, utm_campaign, SUM(CASE WHEN event = 'visit' THEN total ELSE 0 END) as visits, SUM(CASE WHEN event = 'booking' THEN total ELSE 0 END) as bookings")
            ->groupBy('utm_source', 'utm_medium', 'utm_campaign')
            ->orderByDesc('visits')->limit(20)->get();

        $pageViews = $dailyViews->sum();

        return view('admin.reports.website-activity', [
            'days' => $days,
            'start' => $start,
            'end' => $end,
            'selectedPage' => $selectedPage,
            'pageViews' => $pageViews,
            'visitors' => $visitors,
            'checkoutViews' => $checkoutViews,
            'funnel' => [
                'Visitors' => $visitors,
                'Reached checkout' => $checkoutViews,
                'Booked online' => $bookingCount,
                'Paid (full or deposit)' => $paidCount,
            ],
            'conversionRate' => $visitors > 0 ? round($paidCount / $visitors * 100, 1) : null,
            'actionCounts' => $actionCounts,
            'actionLabels' => array_map(fn ($action) => $action[0], WebsiteActivity::ACTIONS),
            'dailyViews' => $dailyViews,
            'busiestDay' => max(1, (int) $dailyViews->max()),
            'topPages' => $topPages,
            'campaigns' => $campaigns,
            'sources' => $traffic->groupBy('source')->map->sum('count'),
            'screens' => $traffic->groupBy('screen')->map->sum('count'),
            'sourceLabels' => WebsiteActivity::SOURCES,
            'screenLabels' => WebsiteActivity::SCREENS,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [, $start, $end, $selectedPage] = $this->period($request);

        $rows = $this->activity($start, $end, $selectedPage)
            ->orderBy('day')->orderBy('page')->orderBy('event')->orderBy('source')->orderBy('screen');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['day', 'page', 'event', 'source', 'screen', 'total']);
            foreach ($rows->cursor() as $row) {
                fputcsv($out, [substr((string) $row->day, 0, 10), $row->page, $row->event, $row->source, $row->screen, $row->total]);
            }
            fclose($out);
        }, "website-activity-{$start->toDateString()}-to-{$end->toDateString()}.csv", ['Content-Type' => 'text/csv']);
    }

    /** @return array{0: int, 1: CarbonImmutable, 2: CarbonImmutable, 3: ?string} */
    private function period(Request $request): array
    {
        $days = $request->integer('days', 30);
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $end = today()->toImmutable();
        $selectedPage = $request->query('page');
        $selectedPage = is_string($selectedPage) && str_starts_with($selectedPage, '/') && strlen($selectedPage) <= 240 ? $selectedPage : null;

        return [$days, $end->subDays($days - 1), $end, $selectedPage];
    }

    private function activity(CarbonImmutable $start, CarbonImmutable $end, ?string $page)
    {
        return DB::table('website_activity_daily')
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])
            ->when($page !== null, fn ($query) => $query->where('page', $page));
    }
}
