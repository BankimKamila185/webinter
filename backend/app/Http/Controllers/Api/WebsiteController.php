<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiGeneration;
use App\Models\Business;
use App\Models\ExtractedFact;
use App\Models\Website;
use App\Models\WebsiteSection;
use App\Models\WebsiteVersion;
use App\Services\BusinessResearchService;
use App\Services\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class WebsiteController extends Controller
{
    public function __construct(
        private readonly GeminiService $geminiService,
        private readonly BusinessResearchService $researchService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $websites = $request->user()
            ->websites()
            ->with(['business:id,business_name,city,category', 'sections'])
            ->latest('websites.updated_at')
            ->get();

        return response()->json(['websites' => $websites]);
    }

    public function generate(Request $request, Business $business): JsonResponse
    {
        $this->authorizeBusinessOwner($request, $business);
        @set_time_limit(120);

        $validated = $request->validate([
            'theme' => ['nullable', 'string', Rule::in(Website::ALLOWED_THEMES)],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'allow_unresolved_conflicts' => ['nullable', 'boolean'],
        ]);

        // Enforce Golden Rule: check for unresolved conflicting facts unless owner already resolved them
        $conflicts = $this->researchService->detectConflicts($business);
        if ($conflicts !== [] && ! ($validated['allow_unresolved_conflicts'] ?? false)) {
            return response()->json([
                'message' => 'Please resolve conflicting business facts before generating the website.',
                'conflicts' => $conflicts,
            ], 422);
        }

        $theme = $validated['theme'] ?? 'modern';
        $instructions = (string) ($validated['instructions'] ?? '');

        $generationLog = AiGeneration::create([
            'website_id' => null,
            'section_id' => null,
            'prompt_summary' => "Generate {$theme} website for {$business->business_name}",
            'generation_status' => 'pending',
        ]);

        try {
            $generated = $this->geminiService->generateWebsiteContent($business, $theme, $instructions);
        } catch (Throwable $e) {
            $generationLog->update([
                'generation_status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 500),
            ]);

            return response()->json([
                'message' => $e->getMessage(),
            ], 424);
        }

        $website = DB::transaction(function () use ($business, $theme, $generated, $generationLog) {
            $slug = $this->generateUniqueSlug($business->business_name . '-' . $business->city);

            $website = Website::create([
                'business_id' => $business->id,
                'website_name' => $generated['website_name'],
                'slug' => $slug,
                'theme' => $theme,
                'status' => Website::STATUS_DRAFT,
            ]);

            foreach ($generated['sections'] as $index => $sectionData) {
                WebsiteSection::create([
                    'website_id' => $website->id,
                    'section_type' => $sectionData['section_type'],
                    'section_title' => $sectionData['section_title'],
                    'content_json' => $sectionData['content_json'],
                    'position' => $index,
                ]);
            }

            $generationLog->update([
                'website_id' => $website->id,
                'generation_status' => 'completed',
            ]);

            return $website;
        });

        return response()->json([
            'website' => $website->load(['business.sources', 'sections', 'versions']),
        ], 201);
    }

    public function show(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsiteOwner($request, $website);

        return response()->json([
            'website' => $website->load(['business.sources', 'business.facts', 'sections', 'versions']),
        ]);
    }

    public function update(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsiteOwner($request, $website);

        $validated = $request->validate([
            'website_name' => ['sometimes', 'required', 'string', 'min:2', 'max:180'],
            'theme' => ['sometimes', 'required', 'string', Rule::in(Website::ALLOWED_THEMES)],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'min:3',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('websites', 'slug')->ignore($website->id),
            ],
            'section_order' => ['sometimes', 'array'],
            'section_order.*' => ['integer'],
        ]);

        DB::transaction(function () use ($website, $validated) {
            $websiteUpdates = array_intersect_key($validated, array_flip(['website_name', 'theme', 'slug']));
            if ($websiteUpdates !== []) {
                $website->update($websiteUpdates);
            }

            if (isset($validated['section_order']) && is_array($validated['section_order'])) {
                foreach ($validated['section_order'] as $position => $sectionId) {
                    WebsiteSection::query()
                        ->where('website_id', $website->id)
                        ->where('id', (int) $sectionId)
                        ->update(['position' => $position]);
                }
            }
        });

        return response()->json([
            'website' => $website->fresh(['business.sources', 'sections', 'versions']),
        ]);
    }

    public function destroy(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsiteOwner($request, $website);
        $website->delete();

        return response()->json(['message' => 'Website deleted successfully.']);
    }

    public function publish(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsiteOwner($request, $website);

        $business = $website->business;
        $hasUnresolvedConflicts = $business->facts()
            ->where('verification_status', ExtractedFact::STATUS_CONFLICTING)
            ->exists();

        if ($hasUnresolvedConflicts) {
            return response()->json([
                'message' => 'Resolve conflicting business facts before publishing.',
            ], 422);
        }

        $website = DB::transaction(function () use ($website) {
            $website->load('sections');

            $latestVersion = (int) ($website->versions()->max('version_number') ?? 0);
            WebsiteVersion::create([
                'website_id' => $website->id,
                'version_number' => $latestVersion + 1,
                'snapshot_json' => [
                    'website_name' => $website->website_name,
                    'theme' => $website->theme,
                    'slug' => $website->slug,
                    'sections' => $website->sections->map(fn ($s) => [
                        'id' => $s->id,
                        'section_type' => $s->section_type,
                        'section_title' => $s->section_title,
                        'content_json' => $s->content_json,
                        'position' => $s->position,
                    ])->values()->all(),
                ],
            ]);

            $website->update([
                'status' => Website::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);

            return $website;
        });

        return response()->json([
            'website' => $website->fresh(['business.sources', 'sections', 'versions']),
        ]);
    }

    public function unpublish(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsiteOwner($request, $website);

        $website->update([
            'status' => Website::STATUS_DRAFT,
            'published_at' => null,
        ]);

        return response()->json([
            'website' => $website->fresh(['business.sources', 'sections', 'versions']),
        ]);
    }

    public function publicShow(string $slug): JsonResponse
    {
        $website = Website::query()
            ->with([
                'business:id,business_name,city,state,country,category,phone,email,address',
                'business.sources' => fn ($q) => $q->where('source_type', 'image')->select('id', 'business_id', 'source_type', 'original_filename'),
                'sections',
            ])
            ->where('slug', $slug)
            ->where('status', Website::STATUS_PUBLISHED)
            ->first();

        if (! $website) {
            return response()->json(['message' => 'Published website not found.'], 404);
        }

        return response()->json(['website' => $website]);
    }

    private function generateUniqueSlug(string $seed): string
    {
        $base = Str::slug($seed) ?: 'business-site';
        $slug = $base;
        $counter = 2;

        while (Website::query()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    private function authorizeBusinessOwner(Request $request, Business $business): void
    {
        if ((int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }
    }

    private function authorizeWebsiteOwner(Request $request, Website $website): void
    {
        $business = $website->business;
        if (! $business || (int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }
    }
}
