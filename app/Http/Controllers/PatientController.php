<?php

namespace App\Http\Controllers;

use App\Enums\IngestionSourceEnum;
use App\Events\Test\TestFileUploadedEvent;
use App\Facades\PatientService\PatientHeaderService;
use App\Facades\PatientService\PatientTestService;
use App\Models\File;
use App\Models\PatientHeader;
use App\Services\PatientService\PatientAccessAuthorizer;
use App\Services\PatientService\TestAttachmentStorageService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HTTPResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientController extends Controller
{
    public function __construct(
        private TestAttachmentStorageService $attachmentStorageService,
        private PatientAccessAuthorizer $patientAccessAuthorizer
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $patients = PatientHeaderService::getPatients($user);
        return Inertia::render('Admin/Patient/PatientList', [
            'patients' => $patients,
        ]);
    }

    /**
     * Check if a user has access to a patient test record.
     * Delegates to shared PatientAccessAuthorizer so PatientController and NotificationReviewController
     * enforce identical role, location, and device authorization rules.
     */
    private function authorizePatientAccess(Request $request, PatientHeader $patient, bool $writeAccess = false): void
    {
        $this->patientAccessAuthorizer->authorize($request->user(), $patient, $writeAccess);
    }

    public function show(Request $request, PatientHeader $patient): Response
    {
        $this->authorizePatientAccess($request, $patient, false);

        $patient->load([
            'device.location',
            'device.deviceType',
            'tests.drug',
            'file',
            'latestInspectorAction.user.reference',
            'latestSupervisorAction.user.reference',
            'actions.user.reference',
        ]);

        return Inertia::render('Admin/Patient/PatientDetails', [
            'patient' => PatientHeaderService::mapPatientModel($patient),
        ]);
    }

    /**
     * Reject manual attachment upload, replacement, or deletion when the test
     * originated from direct PDF device ingestion.
     */
    private function rejectIfPdfIngested(PatientHeader $patient): ?JsonResponse
    {
        if (!$patient->isPdfIngested()) {
            return null;
        }

        return response()->json([
            'status' => false,
            'code' => 'PDF_INGESTION_IMMUTABLE',
            'message' => 'Attachments for PDF-ingested tests are provided during device ingestion and cannot be uploaded, replaced, or deleted.',
            'ingestionSource' => IngestionSourceEnum::PDF->value,
        ], HTTPResponse::HTTP_FORBIDDEN);
    }

    /**
     * Upload an attachment (PDF / Image) for a test record.
     * Strictly restricted to users with the Employee role assigned to the test's device,
     * and only permitted for non-PDF (Excel) ingested tests.
     */
    public function uploadFile(Request $request, PatientHeader $patient): JsonResponse
    {
        $this->authorizePatientAccess($request, $patient, true);

        if ($blocked = $this->rejectIfPdfIngested($patient)) {
            return $blocked;
        }

        $user = $request->user();

        $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,bmp|max:20480',
        ]);

        try {
            $uploadedFile = $request->file('file');
            $file = $this->attachmentStorageService->storeForPatientHeader($patient, $uploadedFile, true);

            \App\Facades\SystemAuditLogService\SystemAuditLogService::logAction(
                $user,
                'TEST_FILE_UPLOADED',
                'PatientHeader',
                (string) $patient->Id,
                "Employee uploaded test attachment: {$file->name}."
            );

            try {
                TestFileUploadedEvent::dispatch($patient, $user, $file);
            } catch (\Throwable $notifyException) {
                logger()->error("Failed to dispatch TestFileUploadedEvent for test #{$patient->Id}: " . $notifyException->getMessage());
            }

            return response()->json([
                'status' => true,
                'message' => 'Test file uploaded successfully!',
                'attachment' => [
                    'id' => $file->id,
                    'name' => $file->name,
                    'url' => route('admin.tests.file.view', $patient->Id),
                    'downloadUrl' => route('admin.tests.file.download', $patient->Id),
                    'isImage' => (bool) $file->is_image,
                    'description' => $file->description,
                    'createdAt' => Carbon::make($file->created_at)->format('M d, Y H:i:s'),
                ],
            ], HTTPResponse::HTTP_CREATED);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to upload test file.',
                'details' => $e->getMessage(),
            ], HTTPResponse::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Preview / view the attachment inline for a test record.
     * Available to all authorized roles (Admin, Supervisor, Inspector for their location, Employee for their devices).
     */
    public function viewFile(Request $request, PatientHeader $patient): StreamedResponse|BinaryFileResponse
    {
        $this->authorizePatientAccess($request, $patient, false);

        $file = $patient->file;
        if (!$file) {
            abort(404, 'No file attached to this test.');
        }

        if (!Storage::disk('public')->exists($file->url)) {
            abort(404, 'The attached file does not exist on storage.');
        }

        $mime = $file->description ?: Storage::disk('public')->mimeType($file->url);

        return Storage::disk('public')->response(
            $file->url,
            $file->name,
            [
                'Content-Type' => $mime ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="' . addslashes($file->name) . '"',
            ]
        );
    }

    /**
     * Download the attachment for a test record.
     * Available to all authorized roles (Admin, Supervisor, Inspector for their location, Employee for their devices).
     */
    public function downloadFile(Request $request, PatientHeader $patient): StreamedResponse|BinaryFileResponse
    {
        $this->authorizePatientAccess($request, $patient, false);

        $file = $patient->file;
        if (!$file) {
            abort(404, 'No file attached to this test.');
        }

        if (!Storage::disk('public')->exists($file->url)) {
            abort(404, 'The attached file does not exist on storage.');
        }

        return Storage::disk('public')->download(
            $file->url,
            $file->name,
            [
                'Content-Type' => $file->description ?: 'application/octet-stream',
            ]
        );
    }

    /**
     * Delete an attachment for a test record.
     * Restricted to users with the Employee role assigned to the test's device.
     */
    public function deleteFile(Request $request, PatientHeader $patient): JsonResponse
    {
        $this->authorizePatientAccess($request, $patient, true);

        if ($blocked = $this->rejectIfPdfIngested($patient)) {
            return $blocked;
        }

        $file = $patient->file;
        if ($file) {
            Storage::disk('public')->delete($file->url);
            $file->delete();
        }

        return response()->json([
            'status' => true,
            'message' => 'Attachment removed successfully!',
        ], HTTPResponse::HTTP_OK);
    }
}

