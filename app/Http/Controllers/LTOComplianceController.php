<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLTOComplianceRequest;
use App\Http\Requests\VerifyLTOComplianceRequest;
use App\Models\LTOCompliance;
use App\Models\UserMotorcycle;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\ScanLtoDocumentRequest;
use App\Services\LtoOcr\LtoDocumentParserInterface;

class LTOComplianceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $query = LTOCompliance::with('user_motorcycle.brand')
                ->whereHas('user_motorcycle', function ($q) {
                    $q->where('user_id', auth()->id());
                });

            if ($request->filled('user_motorcycle_id')) {
                $query->where('user_motorcycle_id', $request->input('user_motorcycle_id'));
            }

            $records = $query->latest()->get();

            return response()->json([
                'message' => 'LTO records retrieved successfully',
                'count' => $records->count(),
                'data' => $records,
            ], 200);
        } catch (Exception $e) {
            Log::error("LTO Index Error: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve LTO records',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function scan(ScanLtoDocumentRequest $request, LtoDocumentParserInterface $parser)
    {
        $fields = $request->validated();

        try {
            $result = $parser->parse(
                $request->file('file'),
                $fields['document_type'],
            );

            if ($result->isRejected()) {
                return response()->json([
                    'message' => $result->rejectionReason ?? 'Document photo could not be read clearly.',
                    'code' => $result->rejectionCode(),
                    'data' => $result->toArray(),
                ], 422);
            }

            return response()->json([
                'message' => 'LTO document scanned successfully. Please review the auto-filled fields.',
                'data' => $result->toArray(),
            ], 200);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'SCAN_PROVIDER_ERROR',
            ], 502);
        } catch (\Throwable $e) {
            Log::error('LTO Document Scan Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Unable to scan document right now. You can still enter details manually.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreLTOComplianceRequest $request, UserMotorcycle $userMotorcycle)
    {
        $this->authorize('create', [LTOCompliance::class, $userMotorcycle]);

        $hasActiveSubmission = LTOCompliance::where('user_motorcycle_id', $userMotorcycle->id)
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($hasActiveSubmission) {
            return response()->json([
                'message' => 'This motorcycle already has an active or pending LTO submission.',
            ], 409);
        }

        $fields = $request->validated();
        $path = null;
        $crUpload = $request->file('cr_file');
        $orUpload = $request->file('or_file');

        if (hash_file('sha256', $crUpload->getRealPath()) === hash_file('sha256', $orUpload->getRealPath())) {
            return response()->json([
                'message' => 'Certificate of Registration (CR) and Official Receipt (OR) must be two different photos.',
                'errors' => [
                    'or_file' => ['Please upload your Official Receipt (OR) separately from your CR photo.'],
                ],
            ], 422);
        }

        $crPath = null;
        $orPath = null;

        DB::beginTransaction();

        try {
            $crPath = $crUpload->store('lto_docs/cr', 'private');
            $orPath = $orUpload->store('lto_docs/or', 'private');

            $lto = LTOCompliance::create([
                'user_motorcycle_id' => $userMotorcycle->id,
                'mv_file_number' => strtoupper(trim($fields['mv_file_number'])),
                'cr_number' => strtoupper(trim($fields['cr_number'])),
                'or_number' => strtoupper(trim($fields['or_number'])),
                'or_date' => $fields['or_date'],
                'lto_field_office' => isset($fields['lto_field_office']) ? trim($fields['lto_field_office']) : null,
                'plate_number' => strtoupper(trim($fields['plate_number'])),
                'engine_number' => strtoupper(trim($fields['engine_number'])),
                'chassis_number' => strtoupper(trim($fields['chassis_number'])),
                'registration_expiry' => $fields['registration_expiry'],
                'cr_file_path' => $crPath,
                'or_file_path' => $orPath,
                'status' => 'pending',
            ]);

            DB::commit();

            return response()->json([
                'message' => 'LTO CR and OR documents submitted for verification.',
                'data' => $lto,
            ], 201);
        } catch (Exception $e) {
            DB::rollBack();

            foreach ([$crPath, $orPath] as $storedPath) {
                if ($storedPath && Storage::disk('private')->exists($storedPath)) {
                    Storage::disk('private')->delete($storedPath);
                }
            }

            Log::error("LTO Store Error: " . $e->getMessage());

            return response()->json([
                'message' => 'LTO Documents Submission Failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(LTOCompliance $ltoCompliance)
    {
        $this->authorize('view', $ltoCompliance);

        try {
            $ltoCompliance->load('user_motorcycle.brand');

            return response()->json([
                'message' => 'LTO record retrieved successfully',
                'data' => $ltoCompliance
            ], 200);
        } catch (Exception $e) {
            Log::error("LTO Show Error [ID: {$ltoCompliance->id}]: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve LTO record',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error'
            ], 500);
        }
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(LTOCompliance $lTOCompliance)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, LTOCompliance $lTOCompliance)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(LTOCompliance $lTOCompliance)
    {
        //
    }

    public function showImage(Request $request, LTOCompliance $ltoCompliance)
    {
        $this->authorize('view', $ltoCompliance);

        $slot = strtolower((string) $request->query('doc', 'cr'));

        if (!in_array($slot, ['cr', 'or'], true)) {
            return response()->json(['message' => 'Invalid document type'], 404);
        }

        $path = $ltoCompliance->resolveDocumentPath($slot);

        if (!$path || !Storage::disk('private')->exists($path)) {
            return response()->json(['message' => 'Document image not found'], 404);
        }

        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('private');

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    //Admin Verification

    public function verify(VerifyLTOComplianceRequest $request, LTOCompliance $ltoCompliance)
    {
        $this->authorize('verify', $ltoCompliance);

        if (!$ltoCompliance->isPending()) {
            return response()->json([
                'message' => 'This LTO Record was already ' . $ltoCompliance->status
            ], 409);
        }

        DB::beginTransaction();
        try {
            $fields = $request->validated();

            $ltoCompliance->update([
                'status' => $fields['status'],
                'rejection_reason' => $fields['status'] === 'rejected' ? $request->rejection_reason : null,
                'remarks' => $fields['remarks'] ?? null,
                'verified_by' => auth()->id(), //admin na nag verify
                'verified_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'message' => "LTO Compliance status updated to {$fields['status']}.",
                'data' => $ltoCompliance
            ], 200);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("LTO Verify Error: " . $e->getMessage());
            return response()->json([
                'message' => 'Something went wrong while updating the status.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error'
            ], 500);
        }
    }

    public function listpending()
    {
        $this->authorize('viewAny', LTOCompliance::class);

        $pending = LTOCompliance::with('user_motorcycle.user')
            ->where('status', 'pending')
            ->latest()
            ->paginate(10);

        return response()->json([
            'message' => 'Pending LTO records retrieved',
            'data' => $pending
        ], 200);
    }

}
