<?php

namespace App\Http\Controllers\Admin;

use App\Admin\AdminPage;
use App\Admin\AdminScope;
use App\Http\Controllers\Controller;
use App\Telemetry\Report;
use Illuminate\Http\Request;

/** The Analytics screen: the telemetry report for the Admin scope (Department users: their Department only). */
class AnalyticsController extends Controller
{
    public function __invoke(Request $request)
    {
        ['actor' => $actor] = AdminPage::resolve($request);

        $scope = AdminScope::current($request);
        $range = Report::parseRange($request->query('range'));
        $scopeLabel = AdminScope::scopeLabel($scope);

        return view('admin.analytics.index', [
            'scopeLabel' => $scopeLabel,
            'props' => [
                'range' => $range,
                'ranges' => Report::ranges(),
                'scopeLabel' => $scopeLabel,
                'report' => Report::forRange(AdminScope::departmentWhere($actor, $scope), $range),
            ],
        ]);
    }
}
