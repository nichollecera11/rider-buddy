<?php

namespace App\Http\Controllers;


use App\Http\Requests\StoreMechanicRequest;
use App\Http\Requests\UpdateMechanicAvailabilityRequest;
use App\Http\Requests\UpdateMechanicRequest;
use App\Http\Requests\VerifyMechanicRequest;
use App\Models\Consultation;
use App\Models\Mechanic;
use Exception;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\SendMechanicOtpRequest;
use App\Http\Requests\VerifyMechanicOtpRequest;
use App\Models\MechanicMedia;
use App\Services\MechanicPhoneOtpService;

class MechanicController extends Controller
{
    private const MEDIA_UPLOADS = [
        'image' => ['collection' => 'profile', 'disk' => 'public', 'dir' => 'mechanics/profiles'],
        'shop_photo' => ['collection' => 'shop_photo', 'disk' => 'public', 'dir' => 'mechanics/shops'],
        'gov_id_front' => ['collection' => 'gov_id_front', 'disk' => 'private', 'dir' => 'mechanic_docs'],
        'gov_id_back' => ['collection' => 'gov_id_back', 'disk' => 'private', 'dir' => 'mechanic_docs'],
        'selfie_with_id' => ['collection' => 'selfie_with_id', 'disk' => 'private', 'dir' => 'mechanic_docs'],
        'mechanic_certificate' => ['collection' => 'mechanic_certificate', 'disk' => 'private', 'dir' => 'mechanic_docs'],
        'nbi_clearance' => ['collection' => 'nbi_clearance', 'disk' => 'private', 'dir' => 'mechanic_docs'],
    ];
    // Public route: no login, so never call auth()->user()->something here

    public function index(Request $request)
    {

        // Validate optional coordinates when supplied.
        $validated = $request->validate([
            'lat' => [
                'sometimes',
                'required_with:lng',
                'numeric',
                'between:-90,90',
            ],
            'lng' => [
                'sometimes',
                'required_with:lat',
                'numeric',
                'between:-180,180',
            ],
        ]);
        try {
            $query = Mechanic::query()
                ->where('is_verified', true)
                ->where('verification_status', 'approved')
                ->where('is_available', true)
                ->whereHas('user', function ($userQuery) {
                    $userQuery->where('is_active', true)
                        ->where('is_banned', false);
                })
                ->with([
                    'user:id,name',
                    'media' => fn($q) => $q->whereIn('collection', MechanicMedia::PUBLIC_COLLECTIONS),
                ])
                ->withCount([
                    'reviews as reviews_count' => fn($q) => $q->visible(),
                ]);
                

            $hasLocation = isset($validated['lat'], $validated['lng']);

            if ($hasLocation) {
                $lat = (float) $validated['lat'];
                $lng = (float) $validated['lng'];

                $query->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->withDistance($lat, $lng);

                if ($query->getConnection()->getDriverName() === 'sqlite') {
                    // Approximate bounding box for a 50 km search radius.

                    $latKm = 111.0;
                    $lngKm = max(111.0 * cos(deg2rad($lat)), 0.01);

                    // Keep the bounding box to narrow down candidates.
                    $latDelta = 50 / $latKm;
                    $lngDelta = 50 / $lngKm;

                    $query->whereBetween('latitude', [
                        max(-90, $lat - $latDelta),
                        min(90, $lat + $latDelta),
                    ])->whereBetween('longitude', [
                                max(-180, $lng - $lngDelta),
                                min(180, $lng + $lngDelta),
                            ]);

                    // Filter candidates to the approximate 50 km circle.
// This uses the same local distance approximation as scopeWithDistance().
                    $query->whereRaw(
                        '(
        ((latitude - ?) * ?) * ((latitude - ?) * ?)
        + ((longitude - ?) * ?) * ((longitude - ?) * ?)
    ) <= ?',
                        [
                            $lat,
                            $latKm,
                            $lat,
                            $latKm,
                            $lng,
                            $lngKm,
                            $lng,
                            $lngKm,
                            2500,
                        ]
                    );

                } else {
                    // PostgreSQL: filter using the distance formula directly.
                    // This avoids HAVING alias issues during pagination.
                    $query->whereRaw(
                        '(
            6371 * acos(
                LEAST(1, GREATEST(-1,
                    cos(radians(?))
                    * cos(radians(latitude))
                    * cos(radians(longitude) - radians(?))
                    + sin(radians(?)) * sin(radians(latitude))
                ))
            )
        ) < ?',
                        [$lat, $lng, $lat, 50]
                    );
                }

                // Nearest mechanics first.
                $query->orderBy('distance', 'asc');
            }

            $query->when($request->search, function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhere('specialization', 'like', "%{$search}%")
                        ->orWhere('shop_name', 'like', "%{$search}%");
                });
            })
                ->when(
                    $request->min_exp,
                    fn($q, $exp) => $q->where(
                        'years_experience',
                        '>=',
                        $exp
                    )
                )
                ->when(
                    $request->service_fee,
                    fn($q, $fee) => $q->where(
                        'service_fee_starts_at',
                        '<=',
                        $fee
                    )
                )
                ->when(
                    $request->available,
                    fn($q) => $q->where('is_available', true)
                )
                ->when(
                    $request->is_24_7,
                    fn($q) => $q->where('is_24_7', true)
                )
                ->when(
                    $request->offers_towing,
                    fn($q) => $q->where('offers_towing', true)
                )
                ->when(
                    $request->boolean('offers_vulcanizing'),
                    fn($q) => $q->where('offers_vulcanizing', true)
                )
                ->when(
                    $request->has('offers_mobile_rescue'),
                    fn($q) => $q->where(
                        'offers_mobile_rescue',
                        $request->boolean('offers_mobile_rescue')
                    )
                )
                ->when($request->emergency_vulcanizing, function ($q) {
                    $q->where('specialization', 'like', '%Vulcanizing%')
                        ->where('is_24_7', true)
                        ->where('offers_towing', true);
                });

            // Without coordinates, show the newest profiles first.
            if (!$hasLocation) {
                $query->latest('id');
            }

            $mechanics = $query->paginate(10)
                ->through(fn($mechanic) => $mechanic->makeHidden([
                    'emergency_contact',
                    'gov_id_type',
                    'phone_verified_at',
                ]));

            return response()->json([
                'message' => 'Mechanics retrieved successfully',
                'data' => $mechanics,
            ], 200);

        } catch (Exception $e) {
            Log::error('Mechanic Index Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to retrieve mechanics',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : 'Server Error',
            ], 500);
        }
    }


    public function store(StoreMechanicRequest $request, MechanicPhoneOtpService $otpService)
    {
        $this->authorize('create', Mechanic::class);

        $uploadedFiles = [];
        $fileKeys = array_keys(self::MEDIA_UPLOADS);
        $verifiedAt = $otpService->getVerifiedTimestamp(
            $request->user()->id,
            (string) $request->input('contact_number'),
            $request->input('phone_verification_token')
        );

        DB::beginTransaction();
        try {
            $payload = $request->safe()->except([...$fileKeys, 'phone_verification_token']);

            // Explicit keys come AFTER the spread so applicants can never self-verify
            $mechanic = Mechanic::create([
                ...$payload,
                'user_id' => auth()->id(),
                'name' => $request->filled('name')
                    ? $request->string('name')->toString()
                    : auth()->user()->name,
                'contact_number' => $otpService->normalizePhone($payload['contact_number']),
                'phone_verified_at' => $verifiedAt ?? now(),
                'is_verified' => false,
                'verification_status' => 'pending',
                'is_available' => $request->boolean('is_available', true),
                'is_24_7' => $request->boolean('is_24_7'),
                'offers_towing' => $request->boolean('offers_towing'),
                'offers_vulcanizing' => $request->boolean('offers_vulcanizing'),
                'offers_mobile_rescue' => $request->boolean('offers_mobile_rescue', true),
            ]);

            foreach (self::MEDIA_UPLOADS as $field => $config) {
                if (!$request->hasFile($field)) {
                    continue;
                }

                $path = $request->file($field)->store($config['dir'], $config['disk']);
                $uploadedFiles[] = ['disk' => $config['disk'], 'path' => $path];

                $mechanic->media()->create([
                    'file_path' => $path,
                    'file_type' => 'image',
                    'collection' => $config['collection'],
                ]);
            }

            DB::commit();
            $otpService->clearVerification($request->user()->id);

            return response()->json([
                'message' => 'Mechanic application submitted for verification.',
                'data' => $mechanic->fresh()->load('media'),
            ], 201);

        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();
            $this->deleteDiskFiles($uploadedFiles);
            return response()->json([
                'message' => 'You already have a mechanic profile.',
            ], 422);
        } catch (Exception $e) {
            DB::rollBack();
            $this->deleteDiskFiles($uploadedFiles);
            Log::error("Mechanic Store Error: " . $e->getMessage());
            return response()->json([
                'message' => 'Error creating mechanic profile',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }


    public function myProfile()
    {
        try {
            $mechanic = auth()->user()
                ->mechanic()
                ->with('media')
                ->first();

            if (!$mechanic) {
                return response()->json([
                    'message' => 'Mechanic profile not found',
                    'data' => null,
                ], 404);
            }

            return response()->json([
                'message' => 'Mechanic profile retrieved successfully',
                'data' => $mechanic,
            ], 200);

        } catch (Exception $e) {
            Log::error('My Mechanic Profile Error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to retrieve mechanic profile',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }


    // Public route: route-model binding returns the 404 for us
    public function show(Mechanic $mechanic)
    {
        try {
            $mechanic->load('user');

            // Only eligible and available mechanics can be viewed publicly.
            if (
                !$mechanic->is_available ||
                !$mechanic->user ||
                !$mechanic->user->canUseMechanicMode()
            ) {
                return response()->json([
                    'message' => 'Mechanic not found or currently unavailable.'
                ], 404);
            }

            $mechanic->load([
                'user:id,name',
                'media' => fn($q) => $q->whereIn('collection', MechanicMedia::PUBLIC_COLLECTIONS),
            ])->makeHidden(['emergency_contact', 'gov_id_type', 'phone_verified_at']);

            return response()->json([
                'message' => 'Mechanic retrieved successfully',
                'data' => $mechanic
            ], 200);
        } catch (Exception $e) {
            Log::error("Mechanic Show Error [ID: {$mechanic->id}]: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve mechanic',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error'
            ], 500);
        }
    }

    public function update(UpdateMechanicRequest $request, Mechanic $mechanic)
    {
        $this->authorize('update', $mechanic);

        $newUploadedFiles = [];
        $replacedOldFiles = [];
        $fileKeys = array_keys(self::MEDIA_UPLOADS);

        DB::beginTransaction();
        try {
            $updates = $request->safe()->except($fileKeys);

            // If a rejected applicant edits their profile/docs, move them back to pending review
            if ($mechanic->isRejected()) {
                $updates['is_verified'] = false;
                $updates['verification_status'] = 'pending';
                $updates['rejection_reason'] = null;
                $updates['verified_by'] = null;
                $updates['verified_at'] = null;
            }

            $mechanic->update($updates);

            foreach (self::MEDIA_UPLOADS as $field => $config) {
                if (!$request->hasFile($field)) {
                    continue;
                }

                $newPath = $request->file($field)->store($config['dir'], $config['disk']);
                $newUploadedFiles[] = ['disk' => $config['disk'], 'path' => $newPath];

                $existing = $mechanic->media()
                    ->where('collection', $config['collection'])
                    ->first();

                if ($existing) {
                    $replacedOldFiles[] = [
                        'disk' => $existing->disk(),
                        'path' => $existing->file_path,
                    ];
                    $existing->update(['file_path' => $newPath]);
                } else {
                    $mechanic->media()->create([
                        'file_path' => $newPath,
                        'file_type' => 'image',
                        'collection' => $config['collection'],
                    ]);
                }
            }

            DB::commit();
            $this->deleteDiskFiles($replacedOldFiles);

            return response()->json([
                'message' => 'Mechanic profile updated successfully',
                'data' => $mechanic->fresh()->load('media'),
            ], 200);

        } catch (Exception $e) {
            DB::rollBack();
            $this->deleteDiskFiles($newUploadedFiles);
            Log::error("Mechanic Update Error: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to update mechanic profile',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }
    /**
     * Verified Mechanic Mode: Toggle online/offline status (and optionally refresh GPS).
     */
    public function toggleAvailability(UpdateMechanicAvailabilityRequest $request)
    {
        $mechanic = $request->user()->mechanic;

        if (!$mechanic) {
            return response()->json([
                'message' => 'Mechanic profile not found.',
            ], 404);
        }

        $this->authorize('update', $mechanic);

        try {
            $fields = $request->validated();

            $nextAvailability = array_key_exists('is_available', $fields)
                ? (bool) $fields['is_available']
                : !$mechanic->is_available;

            $updates = ['is_available' => $nextAvailability];

            if (isset($fields['latitude'], $fields['longitude'])) {
                $updates['latitude'] = $fields['latitude'];
                $updates['longitude'] = $fields['longitude'];
            }
            if ($nextAvailability) {
                $wallet = app(\App\Services\MechanicWalletService::class)->getOrCreateWallet($mechanic);
                if (!$wallet->hasSufficientBalance()) {
                    return response()->json([
                        'status' => 'error',
                        'error_code' => 'INSUFFICIENT_WALLET_BALANCE',
                        'message' => 'You need at least ₱50.00 in service credits to go online. Please top up via GCash.',
                    ], 422);
                }
            }

            $mechanic->update($updates);

            return response()->json([
                'message' => $nextAvailability
                    ? 'You are now online and visible to riders.'
                    : 'You are now offline.',
                'data' => [
                    'id' => $mechanic->id,
                    'is_available' => (bool) $mechanic->is_available,
                    'latitude' => $mechanic->latitude,
                    'longitude' => $mechanic->longitude,
                ],
            ], 200);

        } catch (Exception $e) {
            Log::error("Mechanic Availability Toggle Error [ID: {$mechanic->id}]: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to update availability status.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function destroy(Mechanic $mechanic)
    {
        $this->authorize('delete', $mechanic);

        if (Consultation::withTrashed()->where('mechanic_id', $mechanic->id)->exists()) {
            return response()->json([
                'message' => 'This mechanic has consultation history and cannot be deleted',
            ], 409);
        }

        DB::beginTransaction();
        try {
            $filesToDelete = $mechanic->media()
                ->get()
                ->map(fn(MechanicMedia $media) => [
                    'disk' => $media->disk(),
                    'path' => $media->file_path,
                ])
                ->all();

            $mechanic->media()->delete();
            $mechanic->delete();

            DB::commit();
            $this->deleteDiskFiles($filesToDelete);

            return response()->json([
                'message' => 'Mechanic profile deleted successfully',
            ], 200);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Mechanic Delete Error [ID: {$mechanic->id}]: " . $e->getMessage());
            return response()->json([
                'message' => 'Delete mechanic profile failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    // Admin only: the route sits inside the admin group, and the Policy is the second lock
    // Admin only: route middleware + Policy + state guard
    public function verify(VerifyMechanicRequest $request, Mechanic $mechanic)
    {
        $this->authorize('verify', $mechanic);

        if (!$mechanic->isPending()) {
            return response()->json([
                'message' => "This mechanic profile was already {$mechanic->verification_status}.",
            ], 409);
        }

        $fields = $request->validated();
        $isApproved = $fields['status'] === 'approved';

        if ($isApproved && $mechanic->user?->is_banned) {
            return response()->json([
                'message' => 'Cannot approve a mechanic profile belonging to a banned user.',
            ], 422);
        }

        try {
            $mechanic->update([
                'is_verified' => $isApproved,
                'verification_status' => $fields['status'],
                'rejection_reason' => $isApproved ? null : $fields['rejection_reason'],
                'verified_by' => auth()->id(),
                'verified_at' => now(),
            ]);

            return response()->json([
                'message' => "Mechanic {$mechanic->name} verification status updated to {$fields['status']}.",
                'data' => $mechanic->fresh(),
            ], 200);

        } catch (Exception $e) {
            Log::error("Mechanic Verify Error [ID: {$mechanic->id}]: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to verify mechanic',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }
    public function pendingApplications()
    {
        $this->authorize('viewPending', Mechanic::class);

        $applications = Mechanic::query()
            ->where('verification_status', 'pending')
            ->with(['user:id,name,email', 'media'])
            ->oldest('id')
            ->paginate(15);

        return response()->json([
            'message' => 'Pending mechanic applications retrieved successfully.',
            'data' => $applications,
        ], 200);
    }

    public function showDocument(Mechanic $mechanic, MechanicMedia $media)
    {
        $this->authorize('viewDocument', $mechanic);

        if ($media->mechanic_id !== $mechanic->id) {
            return response()->json([
                'message' => 'Document not found for this mechanic.',
            ], 404);
        }

        $disk = $media->disk();

        if (!Storage::disk($disk)->exists($media->file_path)) {
            return response()->json([
                'message' => 'Document file not found.',
            ], 404);
        }

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);
        abort_unless($storage->exists($media->file_path), 404);

        return $storage->response($media->file_path);
    }

    private function deleteDiskFiles(array $files): void
    {
        foreach ($files as $file) {
            if (!empty($file['disk']) && !empty($file['path'])) {
                Storage::disk($file['disk'])->delete($file['path']);
            }
        }
    }
    public function sendOtp(SendMechanicOtpRequest $request, MechanicPhoneOtpService $otpService)
    {
        $this->authorize('create', Mechanic::class);

        $result = $otpService->send(
            $request->user()->id,
            $request->validated('contact_number')
        );

        $data = [
            'contact_number' => $result['contact_number'],
            'expires_in' => $result['expires_in'],
        ];

        if (!app()->isProduction() && config('app.debug')) {
            $data['debug_otp'] = $result['otp'];
        }

        return response()->json([
            'message' => 'Verification code sent to your phone number.',
            'data' => $data,
        ], 200);
    }

    public function verifyOtp(VerifyMechanicOtpRequest $request, MechanicPhoneOtpService $otpService)
    {
        $this->authorize('create', Mechanic::class);

        $result = $otpService->verify(
            $request->user()->id,
            $request->validated('contact_number'),
            $request->validated('otp')
        );

        if (!$result['verified']) {
            return response()->json([
                'message' => $result['message'],
            ], 422);
        }

        return response()->json([
            'message' => 'Phone number verified successfully.',
            'data' => [
                'contact_number' => $result['contact_number'],
                'phone_verification_token' => $result['phone_verification_token'],
                'verified_at' => $result['verified_at'],
            ],
        ], 200);
    }

    private function deleteFiles(array $paths): void
    {
        if (!empty($paths)) {
            Storage::disk('public')->delete($paths);
        }
    }
}