<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePersonalMaintenanceEntryRequest;
use App\Http\Requests\UpdatePersonalMaintenanceEntryRequest;
use App\Models\PersonalMaintenanceEntry;
use App\Models\UserMotorcycle;
use Illuminate\Http\Request;

class PersonalMaintenanceEntryController extends Controller
{
    /**
     * Display the authenticated user's personal maintenance entries.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', PersonalMaintenanceEntry::class);

        $user = $request->user();

        $query = $user->personalMaintenanceEntries()
            ->with('motorcycle.brand');

        // Optional motorcycle-specific history filter.
        if ($request->filled('user_motorcycle_id')) {
            $motorcycle = UserMotorcycle::withTrashed()
                ->where('id', $request->input('user_motorcycle_id'))
                ->where('user_id', $user->id)
                ->first();

            if (!$motorcycle) {
                return response()->json([
                    'message' => 'Motorcycle not found.',
                ], 404);
            }

            $query->where('user_motorcycle_id', $motorcycle->id);
        }

        $entries = $query->latest('service_date')
            ->latest('id')
            ->get();

        return response()->json([
            'message' => 'Personal maintenance entries retrieved successfully.',
            'count' => $entries->count(),
            'data' => $entries,
        ], 200);
    }

    /**
     * Store a personal maintenance entry.
     */
    public function store(StorePersonalMaintenanceEntryRequest $request)
    {
        $this->authorize('create', PersonalMaintenanceEntry::class);

        $user = $request->user();
        $fields = $request->validated();

        // Only active motorcycles are eligible for new entries.
        // Soft-deleted motorcycles are intentionally excluded.
        $motorcycle = UserMotorcycle::query()
            ->where('id', $fields['user_motorcycle_id'])
            ->where('user_id', $user->id)
            ->first();

        if (!$motorcycle) {
            return response()->json([
                'message' => 'Active motorcycle not found or does not belong to your account.',
            ], 404);
        }

        $entry = new PersonalMaintenanceEntry([
            'service_type' => $fields['service_type'],
            'description' => $fields['description'] ?? null,
            'odometer_reading' => $fields['odometer_reading'] ?? null,
            'service_date' => $fields['service_date'],
            'cost' => $fields['cost'] ?? null,
        ]);

        // Ownership and motorcycle association are assigned server-side.
        $entry->user()->associate($user);
        $entry->motorcycle()->associate($motorcycle);
        $entry->save();

        return response()->json([
            'message' => 'Personal maintenance entry created successfully.',
            'data' => $entry->load('motorcycle.brand'),
        ], 201);
    }

    /**
     * Display a personal maintenance entry.
     */
    public function show(PersonalMaintenanceEntry $personalMaintenanceEntry)
    {
        $this->authorize('view', $personalMaintenanceEntry);

        return response()->json([
            'message' => 'Personal maintenance entry retrieved successfully.',
            'data' => $personalMaintenanceEntry->load('motorcycle.brand'),
        ], 200);
    }

    /**
     * Update a personal maintenance entry.
     */
    public function update(
        UpdatePersonalMaintenanceEntryRequest $request,
        PersonalMaintenanceEntry $personalMaintenanceEntry
    ) {
        $this->authorize('update', $personalMaintenanceEntry);

        $personalMaintenanceEntry->update($request->validated());

        return response()->json([
            'message' => 'Personal maintenance entry updated successfully.',
            'data' => $personalMaintenanceEntry->fresh()->load('motorcycle.brand'),
        ], 200);
    }

    /**
     * Soft-delete a personal maintenance entry.
     */
    public function destroy(PersonalMaintenanceEntry $personalMaintenanceEntry)
    {
        $this->authorize('delete', $personalMaintenanceEntry);

        $personalMaintenanceEntry->delete();

        return response()->json([
            'message' => 'Personal maintenance entry deleted successfully.',
        ], 200);
    }
}
