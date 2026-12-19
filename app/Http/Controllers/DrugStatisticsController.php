<?php

namespace App\Http\Controllers;

use App\Facades\LocationService\LocationService;
use App\Models\Drug;
use App\Services\DrugStatisticsService\DrugStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DrugStatisticsController extends Controller
{
    public function __construct(
        private DrugStatisticsService $drugStatisticsService
    ) {}

    private function authorizeAnalyticsRole(Request $request): void
    {
        $user = $request->user();
        $adminRef = $user ? $user->reference()->first() : null;
        $role = strtolower(trim($adminRef?->role ?? ''));

        if (!in_array($role, ['administrator', 'expert'], true)) {
            abort(403, 'Unauthorized access. Only Administrators and Experts can access drug statistics.');
        }
    }

    public function index(Request $request): Response
    {
        $this->authorizeAnalyticsRole($request);

        $filters = $request->only(['locationId', 'dateFrom', 'dateTo', 'statusScope', 'drugCode']);
        $statistics = $this->drugStatisticsService->getStatistics($filters);
        $locations = LocationService::getLocations();
        $drugs = Drug::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'cut_off'])
            ->map(static fn (Drug $d): array => [
                'id' => (int) $d->id,
                'name' => $d->name,
                'code' => $d->code,
                'cutOff' => $d->cut_off !== null ? (int) $d->cut_off : null,
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/DrugStatistics/DrugStatistics', [
            'statistics' => $statistics,
            'locations' => $locations,
            'drugs' => $drugs,
            'initialFilters' => $filters,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorizeAnalyticsRole($request);

        $filters = $request->only(['locationId', 'dateFrom', 'dateTo', 'statusScope', 'drugCode']);
        $statistics = $this->drugStatisticsService->getStatistics($filters);

        return response()->json([
            'status' => true,
            'data' => $statistics,
        ]);
    }
}
