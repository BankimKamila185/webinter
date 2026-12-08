<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiGeneration;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        $businessesCount = $user->businesses()->count();
        $websites = $user->websites()
            ->with(['business:id,business_name,city,category'])
            ->latest('websites.updated_at')
            ->get();

        $publishedCount = $websites->where('status', Website::STATUS_PUBLISHED)->count();
        $draftCount = $websites->where('status', Website::STATUS_DRAFT)->count();

        $websiteIds = $websites->pluck('id')->all();
        $recentActivity = $websiteIds === []
            ? []
            : AiGeneration::query()
                ->whereIn('website_id', $websiteIds)
                ->latest()
                ->limit(8)
                ->get(['id', 'website_id', 'prompt_summary', 'generation_status', 'created_at']);

        return response()->json([
            'stats' => [
                'total_businesses' => $businessesCount,
                'total_websites' => $websites->count(),
                'published_websites' => $publishedCount,
                'draft_websites' => $draftCount,
            ],
            'websites' => $websites,
            'businesses' => $user->businesses()->withCount(['sources', 'facts', 'websites'])->latest()->get(),
            'recent_activity' => $recentActivity,
        ]);
    }
}
