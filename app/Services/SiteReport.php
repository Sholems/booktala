<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Expense;
use App\Models\Incident;
use App\Models\InventoryItem;
use App\Models\MaintenanceReport;
use App\Models\PatrolScan;
use App\Models\Payslip;
use App\Models\Reservation;
use App\Models\Site;
use App\Models\StaffSchedule;
use App\Models\Task;
use App\Models\VisitorLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One row per site comparing how each location is doing over a period:
 * occupancy and revenue, costs, staff attendance, work and security.
 */
class SiteReport
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();
        $days = (int) $from->diffInDays($to->addSecond()->startOfDay());
        $staffCost = $this->staffCostBySite($from, $to);

        $sites = Site::where('is_active', true)->with('properties')->orderBy('name')->get();
        $siteIds = $sites->pluck('id');
        $propertyIds = $sites->flatMap->properties->pluck('id');
        $siteOf = $sites->flatMap->properties->pluck('site_id', 'id');

        // Every figure is fetched once for all sites and then split per site, so
        // the number of queries stays the same however many sites there are.
        $bySite = fn (Collection $rows, string $key = 'property_id') => $rows->groupBy(fn ($row) => $key === 'property_id' ? $siteOf[$row->property_id] : $row->{$key});
        $countBySite = function ($query, string $key = 'property_id') use ($siteOf) {
            $counts = $query->selectRaw("{$key} as k, COUNT(*) as n")->groupBy($key)->pluck('n', 'k');

            return $key === 'property_id'
                ? $counts->groupBy(fn ($n, $propertyId) => $siteOf[$propertyId], true)->map->sum()
                : $counts;
        };

        $stays = $bySite(Reservation::whereIn('property_id', $propertyIds)
            ->whereIn('booking_status', ['confirmed', 'checked_in', 'checked_out'])
            ->whereDate('check_in', '<=', $to)
            ->whereDate('check_out', '>', $from)
            ->get(['property_id', 'check_in', 'check_out']));

        $revenue = Reservation::whereIn('property_id', $propertyIds)
            ->where('booking_status', 'checked_out')->where('payment_status', 'paid')
            ->whereDate('check_out', '>=', $from)->whereDate('check_out', '<=', $to)
            ->selectRaw('property_id, SUM(subtotal - discount_amount) as total')->groupBy('property_id')->pluck('total', 'property_id')
            ->groupBy(fn ($total, $propertyId) => $siteOf[$propertyId], true)->map->sum();

        $expenses = Expense::whereIn('property_id', $propertyIds)->whereDate('spent_on', '>=', $from)->whereDate('spent_on', '<=', $to)
            ->selectRaw('property_id, charge_to, SUM(amount) as total')->groupBy('property_id', 'charge_to')->get();
        $expenses = $bySite($expenses)->map(fn ($rows) => $rows->groupBy('charge_to')->map->sum('total'));

        $attendance = Attendance::whereIn('site_id', $siteIds)->whereBetween('clock_in_at', [$from, $to])->get()->groupBy('site_id');
        $missedShifts = $countBySite(StaffSchedule::whereIn('site_id', $siteIds)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', min($to, CarbonImmutable::yesterday()->endOfDay()))
            ->whereIn('status', ['scheduled', 'no_show'])
            ->whereDoesntHave('attendance'), 'site_id');

        $completed = $bySite(Task::whereIn('property_id', $propertyIds)->whereBetween('completed_at', [$from, $to])->get(['property_id', 'created_at', 'completed_at']));
        $resolved = $bySite(MaintenanceReport::whereIn('property_id', $propertyIds)->whereBetween('resolved_at', [$from, $to])->get(['property_id', 'created_at', 'resolved_at']));
        $incidents = Incident::whereIn('site_id', $siteIds)->whereBetween('occurred_at', [$from, $to])->get(['site_id', 'severity'])->groupBy('site_id');

        $tasksEscalated = $countBySite(Task::whereIn('property_id', $propertyIds)->whereBetween('escalated_at', [$from, $to]));
        $repairsEscalated = $countBySite(MaintenanceReport::whereIn('property_id', $propertyIds)->whereBetween('escalated_at', [$from, $to]));
        $repairsReported = $countBySite(MaintenanceReport::whereIn('property_id', $propertyIds)->whereBetween('created_at', [$from, $to]));
        $openIncidents = $countBySite(Incident::whereIn('site_id', $siteIds)->where('status', 'open'), 'site_id');
        $visitors = $countBySite(VisitorLog::whereIn('site_id', $siteIds)->whereBetween('arrived_at', [$from, $to]), 'site_id');
        $patrolScans = PatrolScan::join('patrol_checkpoints', 'patrol_checkpoints.id', '=', 'patrol_scans.patrol_checkpoint_id')
            ->whereIn('patrol_checkpoints.site_id', $siteIds)->whereBetween('patrol_scans.scanned_at', [$from, $to])
            ->selectRaw('patrol_checkpoints.site_id as k, COUNT(*) as n')->groupBy('patrol_checkpoints.site_id')->pluck('n', 'k');
        $lowStock = $countBySite(InventoryItem::whereIn('site_id', $siteIds)->where('is_active', true)->low(), 'site_id');

        return $sites->map(function (Site $site) use ($from, $to, $days, $staffCost, $stays, $revenue, $expenses, $attendance, $missedShifts, $completed, $resolved, $incidents, $tasksEscalated, $repairsEscalated, $repairsReported, $openIncidents, $visitors, $patrolScans, $lowStock) {
            $id = $site->id;
            $active = $site->properties->where('status', 'active')->count();

            // Nights booked inside the period (stays crossing the edges count only their part).
            $booked = ($stays[$id] ?? collect())
                ->sum(fn ($r) => max(0, (int) CarbonImmutable::parse($r->check_in)->max($from->startOfDay())
                    ->diffInDays(CarbonImmutable::parse($r->check_out)->min($to->addSecond()->startOfDay()))));
            $available = $active * $days;
            $siteAttendance = $attendance[$id] ?? collect();
            $siteCompleted = $completed[$id] ?? collect();
            $siteResolved = $resolved[$id] ?? collect();
            $siteIncidents = $incidents[$id] ?? collect();

            return [
                'site' => $site,
                'properties' => $site->properties->count(),
                'occupancy' => $available ? round($booked / $available * 100, 1) : null,
                'nights_booked' => $booked,
                'revenue' => round((float) ($revenue[$id] ?? 0), 2),
                'owner_expenses' => round((float) ($expenses[$id]['owner'] ?? 0), 2),
                'company_expenses' => round((float) ($expenses[$id]['company'] ?? 0), 2),
                'staff_cost' => round($staffCost[$id] ?? 0, 2),
                'hours_worked' => round($siteAttendance->sum('worked_minutes') / 60, 1),
                'late_clock_ins' => $siteAttendance->filter->isLate()->count(),
                'off_site_clock_ins' => $siteAttendance->where('clock_in_location', 'off_site')->count(),
                'missed_shifts' => (int) ($missedShifts[$id] ?? 0),
                'tasks_completed' => $siteCompleted->count(),
                'avg_task_hours' => $siteCompleted->isEmpty() ? null : round($siteCompleted->avg(fn ($t) => $t->created_at->diffInMinutes($t->completed_at)) / 60, 1),
                'tasks_escalated' => (int) ($tasksEscalated[$id] ?? 0) + (int) ($repairsEscalated[$id] ?? 0),
                'repairs_reported' => (int) ($repairsReported[$id] ?? 0),
                'repairs_resolved' => $siteResolved->count(),
                'avg_repair_hours' => $siteResolved->isEmpty() ? null : round($siteResolved->avg(fn ($r) => $r->created_at->diffInMinutes($r->resolved_at)) / 60, 1),
                'incidents' => $siteIncidents->count(),
                'serious_incidents' => $siteIncidents->whereIn('severity', ['high', 'critical'])->count(),
                'open_incidents' => (int) ($openIncidents[$id] ?? 0),
                'visitors' => (int) ($visitors[$id] ?? 0),
                'patrol_scans' => (int) ($patrolScans[$id] ?? 0),
                'low_stock_items' => (int) ($lowStock[$id] ?? 0),
            ];
        });
    }

    /**
     * Employer cost (gross + employer pension) from approved pay runs in the
     * period, split across sites by hours worked.
     *
     * @return array<int, float>
     */
    private function staffCostBySite(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $costs = [];
        $slips = Payslip::whereHas('payRun', fn ($q) => $q->whereIn('status', ['approved', 'paid'])
            ->whereDate('period_start', '>=', $from->startOfMonth())->whereDate('period_start', '<=', $to))->get();

        foreach ($slips as $slip) {
            $cost = (float) $slip->gross + (float) $slip->pension_employer;
            foreach ($slip->details['site_split'] ?? [] as $siteId => $share) {
                $costs[(int) $siteId] = ($costs[(int) $siteId] ?? 0) + $cost * $share;
            }
        }

        return $costs;
    }

    /** Column headings for the CSV, in order. */
    public const COLUMNS = [
        'properties' => 'Properties',
        'occupancy' => 'Occupancy %',
        'nights_booked' => 'Nights booked',
        'revenue' => 'Room revenue',
        'owner_expenses' => 'Owner expenses',
        'company_expenses' => 'Company expenses',
        'staff_cost' => 'Staff cost',
        'hours_worked' => 'Hours worked',
        'late_clock_ins' => 'Late clock-ins',
        'off_site_clock_ins' => 'Off-site clock-ins',
        'missed_shifts' => 'Missed shifts',
        'tasks_completed' => 'Tasks completed',
        'avg_task_hours' => 'Avg hours to complete task',
        'tasks_escalated' => 'Work escalated',
        'repairs_reported' => 'Repairs reported',
        'repairs_resolved' => 'Repairs resolved',
        'avg_repair_hours' => 'Avg hours to resolve repair',
        'incidents' => 'Incidents',
        'serious_incidents' => 'High/critical incidents',
        'open_incidents' => 'Open incidents (now)',
        'visitors' => 'Visitors',
        'patrol_scans' => 'Patrol scans',
        'low_stock_items' => 'Low-stock items (now)',
    ];
}
