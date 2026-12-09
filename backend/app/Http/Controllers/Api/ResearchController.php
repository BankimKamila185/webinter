<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\ResearchCandidate;
use App\Models\Source;
use App\Services\BusinessResearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResearchController extends Controller
{
    public function __construct(
        private readonly BusinessResearchService $researchService,
    ) {}

    public function run(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);
        @set_time_limit(120);

        $result = $this->researchService->research($business);

        return response()->json($result);
    }

    public function selectCandidate(Request $request, Business $business, ResearchCandidate $candidate): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        if ((int) $candidate->business_id !== (int) $business->id) {
            abort(404);
        }

        $validated = $request->validate([
            'action' => ['required', 'in:select,reject'],
        ]);

        if ($validated['action'] === 'reject') {
            $candidate->update(['selection_status' => 'rejected']);
        } else {
            $business->researchCandidates()
                ->where('id', '!=', $candidate->id)
                ->update(['selection_status' => 'rejected']);
            $candidate->update(['selection_status' => 'selected']);

            if ($candidate->source_url) {
                $source = Source::firstOrCreate(
                    [
                        'business_id' => $business->id,
                        'source_url' => $candidate->source_url,
                    ],
                    [
                        'source_type' => 'website',
                        'processing_status' => 'pending',
                        'status_message' => 'Confirmed by owner from search results.',
                    ]
                );

                if ($source->processing_status === 'pending') {
                    $this->researchService->processUrlSource($business, $source);
                    $this->researchService->detectConflicts($business);
                }
            }
        }

        return response()->json([
            'candidates' => $business->researchCandidates()->get(),
            'sources' => $business->sources()->latest()->get(),
            'facts' => $business->facts()->with('source')->get(),
            'conflicts' => $this->researchService->detectConflicts($business),
            'missing_fields' => $this->researchService->identifyMissingFields($business),
        ]);
    }

    private function authorizeOwner(Request $request, Business $business): void
    {
        if ((int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }
    }
}
