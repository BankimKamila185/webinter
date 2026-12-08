<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\ExtractedFact;
use App\Services\BusinessResearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FactController extends Controller
{
    public function __construct(
        private readonly BusinessResearchService $researchService,
    ) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        $conflicts = $this->researchService->detectConflicts($business);
        $missingFields = $this->researchService->identifyMissingFields($business);

        return response()->json([
            'facts' => $business->facts()->with('source')->get(),
            'conflicts' => $conflicts,
            'missing_fields' => $missingFields,
            'candidates' => $business->researchCandidates()->get(),
        ]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        $validated = $request->validate([
            'fact_key' => ['required', 'string', 'max:80'],
            'fact_value' => ['required', 'string', 'max:1000'],
        ]);

        $key = trim($validated['fact_key']);
        $value = trim($validated['fact_value']);

        if (in_array($key, BusinessResearchService::SINGLETON_CONFLICT_KEYS, true)) {
            $business->facts()
                ->where('fact_key', $key)
                ->where('verification_status', '!=', ExtractedFact::STATUS_REJECTED)
                ->update(['verification_status' => ExtractedFact::STATUS_REJECTED]);
        }

        $fact = ExtractedFact::create([
            'business_id' => $business->id,
            'source_id' => null,
            'fact_key' => $key,
            'fact_value' => $value,
            'extraction_method' => 'owner_confirmed',
            'verification_status' => ExtractedFact::STATUS_VERIFIED,
            'confidence' => 1.00,
        ]);

        $this->syncBusinessColumn($business, $key, $value);

        return response()->json([
            'fact' => $fact->load('source'),
            'facts' => $business->facts()->with('source')->get(),
            'conflicts' => $this->researchService->detectConflicts($business),
            'missing_fields' => $this->researchService->identifyMissingFields($business),
        ], 201);
    }

    public function verify(Request $request, ExtractedFact $fact): JsonResponse
    {
        $business = $fact->business;
        if (! $business || (int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }

        if (in_array($fact->fact_key, BusinessResearchService::SINGLETON_CONFLICT_KEYS, true)) {
            $business->facts()
                ->where('fact_key', $fact->fact_key)
                ->where('id', '!=', $fact->id)
                ->update(['verification_status' => ExtractedFact::STATUS_REJECTED]);
        }

        $fact->update(['verification_status' => ExtractedFact::STATUS_VERIFIED]);
        $this->syncBusinessColumn($business, $fact->fact_key, $fact->fact_value);

        return response()->json([
            'fact' => $fact->fresh('source'),
            'facts' => $business->facts()->with('source')->get(),
            'conflicts' => $this->researchService->detectConflicts($business),
            'missing_fields' => $this->researchService->identifyMissingFields($business),
        ]);
    }

    public function reject(Request $request, ExtractedFact $fact): JsonResponse
    {
        $business = $fact->business;
        if (! $business || (int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }

        $fact->update(['verification_status' => ExtractedFact::STATUS_REJECTED]);

        return response()->json([
            'fact' => $fact->fresh('source'),
            'facts' => $business->facts()->with('source')->get(),
            'conflicts' => $this->researchService->detectConflicts($business),
            'missing_fields' => $this->researchService->identifyMissingFields($business),
        ]);
    }

    private function syncBusinessColumn(Business $business, string $key, string $value): void
    {
        if (in_array($key, ['business_name', 'description', 'phone', 'email', 'address'], true)) {
            $business->update([$key => $value]);
        }
    }

    private function authorizeOwner(Request $request, Business $business): void
    {
        if ((int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }
    }
}
