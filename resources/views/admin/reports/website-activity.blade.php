@extends('layouts.admin')

@section('title', 'Website Activity')
@section('page_title', 'Website Activity')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <p class="text-sm text-slate-600">{{ $start->format('j M Y') }} – {{ $end->format('j M Y') }} · Public website</p>
        <form method="GET" action="{{ route('admin.website-activity.index') }}" class="flex items-center gap-2">
            @if ($selectedPage !== null)
                <input type="hidden" name="page" value="{{ $selectedPage }}">
            @endif
            <label for="activity-days" class="text-sm font-medium text-slate-700">Period</label>
            <select id="activity-days" name="days" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                @foreach ([7, 30, 90] as $option)
                    <option value="{{ $option }}" @selected($days === $option)>Last {{ $option }} days</option>
                @endforeach
            </select>
            <button class="rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-white" type="submit">Apply</button>
        </form>
    </div>

    @if ($selectedPage !== null)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
            <p class="min-w-0 break-words"><strong>Page:</strong> {{ $selectedPage === '/' ? 'Homepage' : $selectedPage }}</p>
            <a href="{{ route('admin.website-activity.index', ['days' => $days]) }}" class="font-semibold text-primary underline">Show all pages</a>
        </div>
    @endif

    <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach (['Page views' => $pageViews, 'Checkout views' => $checkoutViews, 'Stay searches' => $actionCounts->get('search', 0), 'Share actions' => $actionCounts->get('share', 0)] as $metric => $count)
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <dt class="text-sm font-semibold text-slate-600">{{ $metric }}</dt>
                <dd class="mt-2 text-2xl font-bold text-slate-900">{{ number_format($count) }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="grid gap-4 lg:grid-cols-3">
        @foreach (['Actions' => [$actionLabels, $actionCounts], 'View sources' => [$sourceLabels, $sources], 'Screen sizes' => [$screenLabels, $screens]] as $heading => [$labels, $counts])
            <section class="rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="mb-2 font-bold text-slate-900">{{ $heading }}</h2>
                <dl class="divide-y divide-slate-100">
                    @foreach ($labels as $key => $label)
                        <div class="flex justify-between gap-3 py-2 text-sm">
                            <dt class="text-slate-600">{{ $label }}</dt>
                            <dd class="font-semibold text-slate-900">{{ number_format($counts->get($key, 0)) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-4">
            <h2 class="mb-3 font-bold text-slate-900">Most viewed pages</h2>
            <table class="w-full table-fixed text-left text-sm">
                <thead class="border-b text-slate-600">
                    <tr><th scope="col" class="pb-2">Page</th><th scope="col" class="w-14 pb-2 text-right">Views</th><th scope="col" class="w-16 pb-2 text-right">Actions</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($topPages as $row)
                        <tr>
                            <td class="break-words py-2 pr-2">
                                <a class="font-medium text-primary underline-offset-2 hover:underline" href="{{ route('admin.website-activity.index', ['days' => $days, 'page' => $row->page]) }}">
                                    {{ $row->page === '/' ? 'Homepage' : $row->page }}
                                </a>
                            </td>
                            <td class="py-2 text-right font-semibold">{{ number_format($row->views) }}</td>
                            <td class="py-2 text-right font-semibold">{{ number_format($row->actions) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-3 text-slate-600">No activity recorded in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
        <section class="rounded-xl border border-slate-200 bg-white p-4">
            <h2 class="mb-3 font-bold text-slate-900">Daily page views</h2>
            <div class="max-h-80 overflow-y-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-slate-600"><tr><th scope="col" class="pb-2">Day</th><th scope="col" class="pb-2 text-right">Views</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @for ($day = $end; $day >= $start; $day = $day->subDay())
                            <tr>
                                <td class="py-2">{{ $day->format('D, j M') }}</td>
                                <td class="py-2 text-right font-semibold">{{ number_format($dailyViews->get($day->toDateString(), 0)) }}</td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
