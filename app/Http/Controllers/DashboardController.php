<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Services\NavigationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardService $dashboardService,
        NavigationService $navigationService
    ): View {
        $rawProjectKey = $request->query('project');
        $selectedProjectKey = is_string($rawProjectKey) && mb_strlen(trim($rawProjectKey)) <= 20
            ? trim($rawProjectKey)
            : null;

        $user = $request->user();
        $dashboard = $dashboardService->buildForUser($user, $selectedProjectKey);

        $navigationGroups = $navigationService->forUser(
            $user,
            $dashboard['currentProject'],
            $dashboard['accessibleProjects']
        );

        return view('dashboard.index', [
            'user' => $user,
            'accessibleProjects' => $dashboard['accessibleProjects'],
            'currentProject' => $dashboard['currentProject'],
            'stats' => $dashboard['stats'],
            'workItemStats' => $dashboard['workItemStats'],
            'statusBreakdown' => $dashboard['statusBreakdown'],
            'profileBreakdown' => $dashboard['profileBreakdown'],
            'recentProjects' => $dashboard['recentProjects'],
            'navigationGroups' => $navigationGroups,
        ]);
    }
}
