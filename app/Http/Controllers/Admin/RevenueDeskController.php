<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BooksSnapshot;
use App\Support\RevenueDesk;

/**
 * Revenue desk: the forward tabs beside "Units to push" (Sam, 25 Nov 2026).
 * Demand ahead and Booked ahead are for the finance and operation managers
 * (reports.push). Buildings is also open to Business Development (reports.buildings).
 * Reads only.
 */
class RevenueDeskController extends Controller
{
    private function allow(string ...$permissions): void
    {
        foreach ($permissions as $p) {
            if (admin_can($p)) {
                return;
            }
        }
        abort(403);
    }

    public function demand()
    {
        $this->allow('reports.push');

        $c = RevenueDesk::cached('demand');

        return view('admin.revenue.demand', ['d' => $c['data'], 'at' => $c['at'], 'lead' => RevenueDesk::cached('ahead')['data']['kpi']]);
    }

    public function ahead()
    {
        $this->allow('reports.push');

        $c = RevenueDesk::cached('ahead');

        // Pickup comes from the nightly snapshots (4 Dec 2026); null when the tables are not there yet.
        return view('admin.revenue.ahead', ['d' => $c['data'], 'at' => $c['at'], 'canUnitReport' => admin_can('reports.units'), 'pickup' => BooksSnapshot::pickup()]);
    }

    public function buildings()
    {
        $this->allow('reports.push', 'reports.buildings');

        $c = RevenueDesk::cached('buildings');

        return view('admin.revenue.buildings', ['d' => $c['data'], 'at' => $c['at']]);
    }
}
