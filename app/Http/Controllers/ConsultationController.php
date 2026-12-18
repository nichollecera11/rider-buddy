<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use App\Http\Requests\StoreConsultationRequest;
use App\Http\Requests\UpdateConsultationRequest;
use App\Models\Consultation;
use App\Models\Mechanic;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Auth\Access\AuthorizationException;
use App\Http\Requests\UpdateConsultationLocationRequest;
use Illuminate\Validation\ValidationException;
use App\Services\NotificationService;




class ConsultationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        try {
            // 1. Base Query with Eager Loading (Walay Transaction kay Read-only ni)
            $query = Consultation::with([
                'user:id,name',
                'mechanic:id,user_id,name,shop_name,address,specialization,contact_number,diagnostic_fee_base,rating',
                'mechanic.user:id,name',
                'motorcycle.brand',
                'media',
                'review:id,consultation_id,rating,headline,comment,created_at',
            ]);

            // Rider Mode: only return consultations created by this user.
            $query->where('user_id', $user->id);
            // 3. Proper Filters
            // Filter by Status (e.g., ?status=pending)
            $query->when($request->status, function ($q, $status) {
                $q->where('status', $status);
            })
                // Filter by Type (e.g., ?type=sos)
                ->when($request->type, function ($q, $type) {
                    $q->where('consultation_type', $type);
                })
                // Keyword Search (e.g., ?search=NMAX)
                ->when($request->search, function ($q, $search) {
                    $q->where(function ($innerQuery) use ($search) {
                        // Search sa Issue Description
                        $innerQuery->where('issue_description', 'like', "%{$search}%")
                            // Search sa Motorcycle Table
                            ->orWhereHas('motorcycle', function ($motorcycleQuery) use ($search) {
                            $motorcycleQuery->where('model', 'like', "%{$search}%")
                                ->orWhere('plate_number', 'like', "%{$search}%");
                        });
                    });
                });

            $consultations = $query->latest()->get();

            // if (!$user->mechanic) {
            //     $consultations->each->makeVisible('verification_otp');
            // }

            return response()->json([
                'message' => 'Consultations Retrieved Successfully',
                'count' => $consultations->count(),
                'data' => $consultations,
            ], 200);

        } catch (Exception $e) {
            Log::error('Consultation Index Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to Retrieve Consultations',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error'
            ], 500);
        }
    }
    /**
     * Store a newly created resource in storage.
     */


    public function store(StoreConsultationRequest $request)
    {
        $userId = (int) auth()->id();

        try {
            $result = DB::transaction(function () use ($request, $userId) {
                // Serialize consultation creation for this rider.
                DB::table('users')
                    ->where('id', $userId)
                    ->lockForUpdate()
                    ->first();
                // Recheck motorcycle ownership and availability inside the transaction.
                $motorcycleExists = DB::table('user_motorcycles')
                    ->where('id', $request->input('user_motorcycle_id'))
                    ->where('user_id', $userId)
                    ->whereNull('deleted_at')
                    ->exists();

                if (!$motorcycleExists) {
                    return [
                        'motorcycle_unavailable' => true,
                    ];
                }


                // Prevent a rider from creating multiple unresolved SOS requests.
                if ($request->input('consultation_type') === 'sos') {
                    $existingSOS = Consultation::findUnresolvedSOS($userId);

                    if ($existingSOS) {
                        return [
                            'duplicate' => true,
                            'data' => [
                                'id' => $existingSOS->id,
                                'status' => $existingSOS->status,
                                'consultation_type' => $existingSOS->consultation_type,
                                'created_at' => $existingSOS->created_at,
                            ],
                        ];
                    }
                }

                $mechanic = Mechanic::query()
                    ->where('is_verified', true)
                    ->where('verification_status', 'approved')
                    ->where('is_available', true)
                    ->whereHas('user', function ($query) {
                        $query->where('is_active', true)
                            ->where('is_banned', false);
                    })
                    ->find($request->input('mechanic_id'));

                if (!$mechanic) {
                    return [
                        'ineligible_mechanic' => true,
                    ];
                }

                if (!$mechanic) {
                    return [
                        'ineligible_mechanic' => true,
                    ];
                }

                if ((int) $mechanic->user_id === $userId) {
                    return [
                        'self_booking' => true,
                    ];
                }

                $consultation = Consultation::create([
                    ...$request->safe()->except(['images', 'videos']),
                    'user_id' => $userId,
                    'agreed_diagnostic_fee' => $mechanic->diagnostic_fee_base,
                    'status' => 'pending',
                    'payment_status' => 'pending',
                    'payment_method' => $request->input('payment_method') ?: 'cash',
                    'verification_otp' => Consultation::generateVerificationOtp(),
                    'verification_otp_created_at' => now(),
                ]);

                $consultation->attachMedia($request);

                return [
                    'duplicate' => false,
                    'consultation' => $consultation,
                ];
            });



            if ($result['motorcycle_unavailable'] ?? false) {
                return response()->json([
                    'message' => 'Selected motorcycle is no longer available. Please refresh your garage and try again.',
                ], 422);
            }

            if ($result['duplicate'] ?? false) {
                return response()->json([
                    'message' => 'You already have an unresolved SOS request. Please check its status before submitting another.',
                    'data' => $result['data'],
                ], 409);
            }
            if ($result['ineligible_mechanic'] ?? false) {
                return response()->json([
                    'message' => 'This mechanic is not verified or is currently unavailable.',
                ], 422);
            }
            if ($result['self_booking'] ?? false) {
                return response()->json([
                    'message' => 'You cannot book your own mechanic profile.',
                    'errors' => [
                        'mechanic_id' => ['You cannot book your own mechanic profile.'],
                    ],
                ], 422);
            }

            $consultation = $result['consultation'];

            if ($consultation->mechanic?->user_id) {
                $isSos = $consultation->consultation_type === 'sos';
                app(NotificationService::class)->notify(
                    userId: (int) $consultation->mechanic->user_id,
                    category: 'emergency',
                    type: $isSos ? 'sos_request_created' : 'consultation_request_created',
                    title: $isSos ? 'New SOS Rescue Request' : 'New Service Request',
                    body: "Rider {$consultation->user?->name} needs help: " . str($consultation->issue_description)->limit(90),
                    actionRoute: "/consultation/{$consultation->id}",
                    meta: ['consultation_id' => $consultation->id],
                );
            }

            return response()->json([
                'message' => 'Consultation Created Successfully',
                'data' => $consultation
                    ->makeVisible('verification_otp')
                    ->load(
                        'media',
                        'mechanic.user:id,name',
                        'motorcycle.brand',
                        'user:id,name'
                    ),
            ], 201);

        } catch (\Throwable $e) {
            Log::error('Create Consultation Error', [
                'user_id' => $userId,
                'exception' => $e,
            ]);

            return response()->json([
                'message' => 'Error Creating Consultation',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : 'Server Error',
            ], 500);
        }
    }
    /**
     * Display the specified resource.
     */
    public function show(Consultation $consultation)
    {
        $this->authorize('view', $consultation);

        try {
            $consultation->loadMissing('mechanic');
            $isAssignedMechanic = $consultation->mechanic
                && (int) $consultation->mechanic->user_id === (int) auth()->id();

            $consultation->load([
                'user:id,name',
                'mechanic.user:id,name',
                'motorcycle.brand:id,name',
                'media',
                'review:id,consultation_id,rating,headline,comment,created_at',
                'diagnosticReport' => function ($query) use ($isAssignedMechanic) {
                    // Riders only see issued reports; the assigned mechanic sees drafts too.
                    if (!$isAssignedMechanic) {
                        $query->where('status', 'issued');
                    }
                },
                'maintenanceLogs' => fn($query) => $query->latest(),
            ]);

            if ($consultation->user_id === auth()->id()) {
                $consultation->makeVisible('verification_otp');
            }

            return response()->json([
                'message' => 'Consultation Details Retrieved',
                'data' => $consultation,
            ], 200);
        } catch (Exception $e) {
            Log::error("Consultation Show Error [ID: {$consultation->id}]: " . $e->getMessage());
            return response()->json([
                'message' => 'Failed to retrieve Consultation',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }
    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateConsultationRequest $request, Consultation $consultation)
    {
        $this->authorize('update', $consultation);

        try {
            $updatedConsultation = DB::transaction(function () use ($request, $consultation) {

                // Lock the consultation to prevent simultaneous status changes.
                $lockedConsultation = Consultation::whereKey($consultation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Recheck authorization against the locked record.
                $this->authorize('update', $lockedConsultation);

                // Completed consultations are permanently read-only.
                if ($lockedConsultation->status === 'completed') {
                    throw ValidationException::withMessages([
                        'status' => 'Completed consultations cannot be modified.',
                    ]);
                }
                if ($lockedConsultation->status === 'cancelled') {
                    throw ValidationException::withMessages([
                        'status' => 'Cancelled consultations cannot be modified.',
                    ]);
                }

                $validated = $request->validated();
                $requestedStatus = $validated['status'] ?? null;

                $fields = [];

                // Only allow mechanics to update these service-related fields.
                foreach ([
                    'mechanic_notes',
                    'suggested_parts',
                    'estimated_repair_costs',
                ] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $fields[$field] = $validated[$field];
                    }
                }

                if ($requestedStatus) {

                    // A mechanic can accept only a pending consultation.
                    if ($requestedStatus === 'accepted') {
                        if ($lockedConsultation->status !== 'pending') {
                            throw ValidationException::withMessages([
                                'status' => 'Only pending consultations can be accepted.',
                            ]);
                        }
                    }

                    // Service can only start after rider-confirmed QR arrival.
                    elseif ($requestedStatus === 'ongoing') {
                        throw ValidationException::withMessages([
                            'status' => 'Service can only start after the rider confirms QR arrival verification.',
                        ]);
                    }

                    $fields['status'] = $requestedStatus;
                }


                $lockedConsultation->update($fields);

                // Preserve existing media attachment functionality.
                $lockedConsultation->attachMedia($request);

                return $lockedConsultation->fresh()
                    ->load('media', 'user:id,name', 'motorcycle');
            });
            if ($updatedConsultation->wasChanged('status') && $updatedConsultation->status === 'accepted') {
                app(NotificationService::class)->notify(
                    userId: (int) $updatedConsultation->user_id,
                    category: 'emergency',
                    type: 'consultation_accepted',
                    title: 'Mechanic Accepted Your Request',
                    body: ($updatedConsultation->mechanic?->shop_name ?: $updatedConsultation->mechanic?->name ?: 'Your mechanic') . ' is heading your way.',
                    actionRoute: "/consultation/{$updatedConsultation->id}",
                    meta: ['consultation_id' => $updatedConsultation->id],
                );
            }

            return response()->json([
                'message' => 'Consultation Updated Successfully',
                'data' => $updatedConsultation,
            ], 200);

        } catch (ValidationException $e) {
            throw $e;

        } catch (\Throwable $e) {
            Log::error("Consultation Update Error [ID: {$consultation->id}]", [
                'exception' => $e,
            ]);

            return response()->json([
                'message' => 'Update Failed',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : 'Server Error',
            ], 500);
        }
    }
    /**
     * Remove the specified resource from storage.
     */


    public function destroy(Request $request, Consultation $consultation)
    {
        // Only the consultation owner can cancel.
        $this->authorize('delete', $consultation);

        $cancelledBy = (int) auth()->id();

        try {
            $result = DB::transaction(function () use ($request, $consultation, $cancelledBy) {
                // Lock the row to prevent simultaneous status changes.
                $lockedConsultation = Consultation::whereKey($consultation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Recheck status after acquiring the lock.
                if (!$lockedConsultation->isCancellable()) {
                    return [
                        'cancelled' => false,
                        'consultation' => $lockedConsultation,
                    ];
                }

                // Lock rider cancellation once repair work has been logged on an ongoing job.
                if (
                    $lockedConsultation->status === 'ongoing' &&
                    $lockedConsultation->maintenanceLogs()->exists()
                ) {
                    return [
                        'has_maintenance_logs' => true,
                        'consultation' => $lockedConsultation,
                    ];
                }

                $reason = trim((string) $request->input('reason', ''));

                // Accepted and ongoing cancellations require a reason.
                if (
                    $lockedConsultation->status !== 'pending' &&
                    (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000)
                ) {
                    return [
                        'invalid_reason' => true,
                    ];
                }

                $lockedConsultation->cancel(
                    $cancelledBy,
                    $reason
                );

                return [
                    'cancelled' => true,
                    'status' => $lockedConsultation->status,
                    'consultation' => $lockedConsultation,
                ];
            });

            if ($result['has_maintenance_logs'] ?? false) {
                return response()->json([
                    'message' => 'Cannot cancel an ongoing consultation once maintenance work has been logged.',
                ], 422);
            }

            if ($result['invalid_reason'] ?? false) {
                return response()->json([
                    'message' => 'Please provide a cancellation reason between 10 and 1000 characters.',
                ], 422);
            }

            if (!$result['cancelled']) {
                return response()->json([
                    'message' => 'Cannot cancel consultation. It is already '
                        . $result['consultation']->status,
                ], 409);
            }

            $isPending = $result['status'] === 'pending';

            $otherUserId = auth()->id() === (int) $consultation->user_id
                ? (int) ($consultation->mechanic?->user_id ?? 0)
                : (int) $consultation->user_id;

            if ($otherUserId > 0) {
                app(NotificationService::class)->notify(
                    userId: $otherUserId,
                    category: 'emergency',
                    type: 'consultation_cancelled',
                    title: "Request #{$consultation->id} Cancelled",
                    body: $request->input('cancellation_reason')
                    ? 'Reason: ' . str($request->input('cancellation_reason'))->limit(100)
                    : 'This consultation request was cancelled.',
                    actionRoute: "/consultation/{$consultation->id}",
                    meta: ['consultation_id' => $consultation->id],
                );
            }

            return response()->json([
                'message' => $isPending
                    ? 'Consultation Successfully Deleted'
                    : 'Consultation Successfully Cancelled',
                'data' => $result['consultation'],
            ], 200);

        } catch (Exception $e) {
            Log::error(
                "Consultation Cancellation Error[{$consultation->id}]: "
                . $e->getMessage()
            );

            return response()->json([
                'message' => 'Failed to Cancel Consultation',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function updateLocation(
        UpdateConsultationLocationRequest $request,
        Consultation $consultation
    ) {
        $this->authorize('updateLocation', $consultation);

        try {
            $updatedConsultation = DB::transaction(function () use ($request, $consultation) {

                // Lock consultation to prevent simultaneous status/location changes.
                $lockedConsultation = Consultation::whereKey($consultation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Recheck ownership and status against the locked record.
                $this->authorize('updateLocation', $lockedConsultation);

                $validated = $request->validated();

                $latitude = round((float) $validated['latitude'], 8);
                $longitude = round((float) $validated['longitude'], 8);
                $now = now();

                // Check if an unconfirmed QR is still active.
                $hasActiveQr = $lockedConsultation->qrChallenges()
                    ->whereNull('confirmed_at')
                    ->whereNull('revoked_at')
                    ->where(function ($query) use ($now) {
                        $query->where(function ($query) use ($now) {
                            $query->whereNull('scanned_at')
                                ->where('expires_at', '>', $now);
                        })->orWhere(function ($query) use ($now) {
                            $query->whereNotNull('scanned_at')
                                ->where('confirmation_expires_at', '>', $now);
                        });
                    })
                    ->exists();

                $oldLatitude = $lockedConsultation->latitude;
                $oldLongitude = $lockedConsultation->longitude;

                $shouldRevokeQr = false;
                $keepOriginalCoordinates = false;

                if ($hasActiveQr) {
                    if ($oldLatitude === null || $oldLongitude === null) {
                        // No reliable reference coordinates.
                        $shouldRevokeQr = true;
                    } else {
                        $distance = $this->calculateDistanceInMeters(
                            (float) $oldLatitude,
                            (float) $oldLongitude,
                            $latitude,
                            $longitude
                        );

                        if ($distance > 50) {
                            $shouldRevokeQr = true;
                        } else {
                            // Preserve original coordinates to prevent cumulative GPS drift.
                            $keepOriginalCoordinates = true;
                        }
                    }
                }

                $lockedConsultation->update([
                    'latitude' => $keepOriginalCoordinates
                        ? $oldLatitude
                        : $latitude,
                    'longitude' => $keepOriginalCoordinates
                        ? $oldLongitude
                        : $longitude,
                    'location_name' => array_key_exists('location_name', $validated)
                        ? $validated['location_name']
                        : $lockedConsultation->location_name,
                ]);

                // Revoke unconfirmed QR challenges when movement exceeds 50 meters.
                if ($shouldRevokeQr) {
                    $lockedConsultation->qrChallenges()
                        ->whereNull('confirmed_at')
                        ->whereNull('revoked_at')
                        ->update([
                            'revoked_at' => $now,
                            'updated_at' => $now,
                        ]);
                }

                return $lockedConsultation->fresh();
            });

            return response()->json([
                'message' => 'Breakdown location updated successfully.',
                'data' => $updatedConsultation,
            ], 200);

        } catch (AuthorizationException $e) {
            throw $e;

        } catch (\Throwable $e) {
            Log::error("Consultation Location Update Error [ID: {$consultation->id}]", [
                'exception' => $e,
            ]);

            return response()->json([
                'message' => 'Location update failed.',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : 'Server Error',
            ], 500);
        }
    }

    public function complete(Request $request, Consultation $consultation)
    {
        $this->authorize('update', $consultation);

        try {
            $result = DB::transaction(function () use ($request, $consultation) {
                $lockedConsultation = Consultation::whereKey($consultation->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Recheck authorization after acquiring the lock.
                $this->authorize('update', $lockedConsultation);

                $user = $request->user();
                $mechanic = $user->mechanic;

                if (!$user->canUseMechanicMode()) {
                    return [
                        'completed' => false,
                        'status' => 403,
                        'message' => 'Your account is not authorized to complete consultations.',
                    ];
                }

                // Confirm that the mechanic account is eligible.
                if (
                    !$user->is_active ||
                    $user->is_banned ||
                    !$mechanic ||
                    !$mechanic->is_verified
                ) {
                    return [
                        'completed' => false,
                        'status' => 403,
                        'message' => 'Your account is not authorized to complete consultations.',
                    ];
                }

                // Prevent duplicate or invalid completion.
                if ($lockedConsultation->status === 'completed') {
                    app(\App\Services\MechanicWalletService::class)->deductConsultationCommission($consultation);
                    return [
                        'completed' => false,
                        'status' => 409,
                        'message' => 'This consultation has already been completed.',
                    ];
                }

                if ($lockedConsultation->status !== 'ongoing') {
                    return [
                        'completed' => false,
                        'status' => 422,
                        'message' => 'Only ongoing consultations can be completed.',
                    ];
                }

                // Confirm that the motorcycle still belongs to the rider.
                $motorcycleBelongsToRider = $lockedConsultation->motorcycle()
                    ->where('user_id', $lockedConsultation->user_id)
                    ->exists();

                if (!$motorcycleBelongsToRider) {
                    return [
                        'completed' => false,
                        'status' => 422,
                        'message' => 'The consultation motorcycle does not belong to the rider.',
                    ];
                }

                // Require at least one valid, mechanic-verified service record.
                $hasVerifiedMaintenanceLog = $lockedConsultation->maintenanceLogs()
                    ->where('mechanic_id', $lockedConsultation->mechanic_id)
                    ->where('user_motorcycle_id', $lockedConsultation->user_motorcycle_id)
                    ->where('is_verified_by_mechanic', true)
                    ->exists();

                if (!$hasVerifiedMaintenanceLog) {
                    return [
                        'completed' => false,
                        'status' => 422,
                        'message' => 'A verified maintenance log is required before completing this consultation.',
                    ];
                }

                // Complete the service without changing payment status.
                $lockedConsultation->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);

                app(\App\Services\MechanicWalletService::class)
                    ->deductConsultationCommission($lockedConsultation);

                return [
                    'completed' => true,
                    'consultation' => $lockedConsultation->fresh(),
                ];
            });

            if (!$result['completed']) {
                return response()->json([
                    'message' => $result['message'],
                ], $result['status']);
            }

            return response()->json([
                'message' => 'Consultation completed successfully.',
                'data' => $result['consultation'],
            ], 200);

        } catch (AuthorizationException $e) {
            return response()->json([
                'message' => 'You are not authorized to complete this consultation.',
            ], 403);

        } catch (Exception $e) {
            Log::error(
                "Consultation Completion Error[{$consultation->id}]: "
                . $e->getMessage()
            );

            return response()->json([
                'message' => 'Failed to complete consultation.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }


    public function mechanicRequests(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user->canUseMechanicMode()) {
                return response()->json([
                    'message' => 'Unauthorized, You are not eligible to use Mechanic Mode.',
                ], 403);
            }

            $mechanic = $user->mechanic;

            $consultations = Consultation::where('mechanic_id', $mechanic->id)
                ->with(['user:id,name', 'motorcycle.brand', 'media'])
                ->when($request->status, fn($q, $status) => $q->where('status', $status))
                ->when($request->type, fn($q, $type) => $q->where('consultation_type', $type))
                ->latest()
                ->get();

            return response()->json([
                'message' => 'Mechanic Job Board Retrieved',
                'count' => $consultations->count(),
                'data' => $consultations,
            ], 200);
        } catch (Exception $e) {
            Log::error('Mechanic Requests Error: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Server Error, Please come back later',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }

    public function mechanicDashboard(Request $request)
    {
        try {
            $user = $request->user();
            $mechanic = $user->mechanic;

            $statusCounts = Consultation::where('mechanic_id', $mechanic->id)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $completedToday = Consultation::where('mechanic_id', $mechanic->id)
                ->where('status', 'completed')
                ->whereDate('updated_at', today())
                ->count();

            $activeConsultation = Consultation::where('mechanic_id', $mechanic->id)
                ->whereIn('status', ['accepted', 'ongoing'])
                ->with(['user:id,name', 'motorcycle.brand', 'media'])
                ->latest('updated_at')
                ->first();

            return response()->json([
                'status' => 'success',
                'data' => [
                    'mechanic' => [
                        'id' => $mechanic->id,
                        'shop_name' => $mechanic->shop_name,
                        'is_available' => (bool) $mechanic->is_available,
                        'verification_status' => $mechanic->verification_status,
                        'rating' => (float) ($mechanic->rating ?? 0),
                        'latitude' => $mechanic->latitude,
                        'longitude' => $mechanic->longitude,
                    ],
                    'counts' => [
                        'pending' => (int) ($statusCounts['pending'] ?? 0),
                        'accepted' => (int) ($statusCounts['accepted'] ?? 0),
                        'ongoing' => (int) ($statusCounts['ongoing'] ?? 0),
                        'completed_today' => $completedToday,
                        'total_completed' => (int) ($statusCounts['completed'] ?? 0),
                    ],
                    'active_consultation' => $activeConsultation,
                ],
            ], 200);
        } catch (Exception $e) {
            Log::error('Mechanic Dashboard Error: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to load mechanic dashboard.',
                'error' => config('app.debug') ? $e->getMessage() : 'Server Error',
            ], 500);
        }
    }
    /**
     * Calculate the distance between two GPS coordinates in meters.
     */
    private function calculateDistanceInMeters(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2
    ): float {
        $earthRadius = 6371000; // Earth's average radius in meters.

        $latDifference = deg2rad($lat2 - $lat1);
        $lonDifference = deg2rad($lon2 - $lon1);

        $a = sin($latDifference / 2) ** 2
            + cos(deg2rad($lat1))
            * cos(deg2rad($lat2))
            * sin($lonDifference / 2) ** 2;

        // Prevent floating-point precision issues.
        $a = min(1, max(0, $a));

        $centralAngle = 2 * atan2(
            sqrt($a),
            sqrt(1 - $a)
        );

        return $earthRadius * $centralAngle;
    }
}
