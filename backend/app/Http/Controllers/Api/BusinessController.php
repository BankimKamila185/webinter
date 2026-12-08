<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\ExtractedFact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BusinessController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $businesses = $request->user()
            ->businesses()
            ->withCount(['sources', 'facts', 'websites'])
            ->latest()
            ->get();

        return response()->json(['businesses' => $businesses]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_name' => ['required', 'string', 'min:2', 'max:200'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'category' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $business = DB::transaction(function () use ($request, $validated) {
            $business = Business::create([
                'user_id' => $request->user()->id,
                'business_name' => trim($validated['business_name']),
                'city' => trim($validated['city']),
                'state' => isset($validated['state']) ? trim($validated['state']) : null,
                'country' => isset($validated['country']) && trim($validated['country']) !== ''
                    ? trim($validated['country'])
                    : 'India',
                'category' => trim($validated['category']),
                'description' => isset($validated['description']) ? trim($validated['description']) : null,
                'phone' => isset($validated['phone']) ? trim($validated['phone']) : null,
                'email' => isset($validated['email']) ? mb_strtolower(trim($validated['email'])) : null,
                'address' => isset($validated['address']) ? trim($validated['address']) : null,
            ]);

            $ownerFacts = [
                'business_name' => $business->business_name,
                'city' => $business->city,
                'category' => $business->category,
                'description' => $business->description,
                'phone' => $business->phone,
                'email' => $business->email,
                'address' => $business->address,
            ];

            foreach ($ownerFacts as $key => $value) {
                if (is_string($value) && trim($value) !== '') {
                    ExtractedFact::create([
                        'business_id' => $business->id,
                        'source_id' => null,
                        'fact_key' => $key,
                        'fact_value' => trim($value),
                        'extraction_method' => 'owner_input',
                        'verification_status' => ExtractedFact::STATUS_VERIFIED,
                        'confidence' => 1.00,
                    ]);
                }
            }

            return $business;
        });

        return response()->json([
            'business' => $business->load(['sources', 'facts.source', 'researchCandidates', 'websites']),
        ], 201);
    }

    public function show(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        return response()->json([
            'business' => $business->load(['sources', 'facts.source', 'researchCandidates', 'websites']),
        ]);
    }

    public function update(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        $validated = $request->validate([
            'business_name' => ['sometimes', 'required', 'string', 'min:2', 'max:200'],
            'city' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'category' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $business->update($validated);

        return response()->json([
            'business' => $business->fresh(['sources', 'facts.source', 'researchCandidates', 'websites']),
        ]);
    }

    public function destroy(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        foreach ($business->sources as $source) {
            if ($source->file_path && Storage::disk('local')->exists($source->file_path)) {
                Storage::disk('local')->delete($source->file_path);
            }
        }

        $business->delete();

        return response()->json(['message' => 'Business deleted successfully.']);
    }

    private function authorizeOwner(Request $request, Business $business): void
    {
        if ((int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'You do not have permission to access this business.');
        }
    }
}
