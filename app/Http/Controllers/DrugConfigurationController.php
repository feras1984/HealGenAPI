<?php

namespace App\Http\Controllers;

use App\Http\Requests\DrugConfigurationRequest;
use App\Models\Drug;
use App\Services\DrugService\DrugConfigurationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HTTPResponse;

class DrugConfigurationController extends Controller
{
    public function __construct(
        private DrugConfigurationService $drugConfigurationService
    ) {}

    private function authorizeAdministrator(Request $request): void
    {
        $user = $request->user();
        $adminRef = $user ? $user->reference()->first() : null;
        $role = strtolower(trim((string) ($adminRef?->role ?? '')));

        if ($role !== 'administrator') {
            abort(403, 'Unauthorized access. Only Administrators can manage drug configuration.');
        }
    }

    public function index(Request $request): Response
    {
        $this->authorizeAdministrator($request);

        return Inertia::render('Admin/DrugConfiguration/DrugConfigurationList', [
            'drugs' => $this->drugConfigurationService->getAll(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorizeAdministrator($request);

        return response()->json([
            'status' => true,
            'data' => $this->drugConfigurationService->getAll(),
        ]);
    }

    public function store(DrugConfigurationRequest $request): JsonResponse
    {
        $this->authorizeAdministrator($request);

        try {
            $drug = $this->drugConfigurationService->create($request->validated(), $request->user());

            return response()->json([
                'status' => true,
                'message' => 'Drug configuration created successfully.',
                'drug' => $this->drugConfigurationService->mapDrugModel($drug),
            ], HTTPResponse::HTTP_CREATED);
        } catch (QueryException $exception) {
            return response()->json([
                'status' => false,
                'message' => 'The drug code has already been taken.',
                'errors' => [
                    'code' => ['The drug code has already been taken.'],
                ],
            ], HTTPResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function update(DrugConfigurationRequest $request, Drug $drug): JsonResponse
    {
        $this->authorizeAdministrator($request);

        try {
            $updated = $this->drugConfigurationService->update($drug, $request->validated(), $request->user());

            return response()->json([
                'status' => true,
                'message' => 'Drug configuration updated successfully.',
                'drug' => $this->drugConfigurationService->mapDrugModel($updated),
            ], HTTPResponse::HTTP_OK);
        } catch (QueryException $exception) {
            return response()->json([
                'status' => false,
                'message' => 'The drug code has already been taken.',
                'errors' => [
                    'code' => ['The drug code has already been taken.'],
                ],
            ], HTTPResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function destroy(Request $request, Drug $drug): JsonResponse
    {
        $this->authorizeAdministrator($request);

        $this->drugConfigurationService->delete($drug, $request->user());

        return response()->json([
            'status' => true,
            'message' => 'Drug configuration deleted successfully.',
        ], HTTPResponse::HTTP_OK);
    }

    public function validateCode(Request $request, $id = null): JsonResponse
    {
        $this->authorizeAdministrator($request);

        $code = (string) $request->input('code', '');
        $ignoreId = is_numeric($id) && (int) $id > 0 ? (int) $id : null;
        $available = $this->drugConfigurationService->isCodeAvailable($code, $ignoreId);

        return response()->json([
            'status' => $available,
        ]);
    }
}
