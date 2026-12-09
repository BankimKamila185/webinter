<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiGeneration;
use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SectionController extends Controller
{
    public function __construct(
        private readonly GeminiService $geminiService,
    ) {}

    public function store(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsiteOwner($request, $website);

        $validated = $request->validate([
            'section_type' => ['required', 'string', Rule::in(WebsiteSection::ALLOWED_TYPES)],
            'section_title' => ['nullable', 'string', 'max:120'],
            'content_json' => ['nullable', 'array'],
        ]);

        $type = $validated['section_type'];
        $maxPos = (int) ($website->sections()->max('position') ?? -1);

        $defaultContent = $validated['content_json'] ?? [
            'heading' => $validated['section_title'] ?? ucfirst($type),
            'subheading' => null,
            'body' => null,
            'cta_label' => null,
            'cta_target' => null,
            'phone' => null,
            'email' => null,
            'address' => null,
            'hours' => null,
            'items' => [],
            'image_source_ids' => [],
            'source_fact_ids' => [],
        ];

        $section = WebsiteSection::create([
            'website_id' => $website->id,
            'section_type' => $type,
            'section_title' => $validated['section_title'] ?? ucfirst($type),
            'content_json' => $defaultContent,
            'position' => $maxPos + 1,
        ]);

        return response()->json(['section' => $section], 201);
    }

    public function update(Request $request, WebsiteSection $section): JsonResponse
    {
        $website = $section->website;
        $this->authorizeWebsiteOwner($request, $website);

        $validated = $request->validate([
            'section_title' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'content_json' => ['sometimes', 'required', 'array'],
            'position' => ['sometimes', 'integer', 'min:0'],
        ]);

        $updates = [];
        if (isset($validated['section_title'])) {
            $updates['section_title'] = strip_tags(trim($validated['section_title']));
        }
        if (isset($validated['position'])) {
            $updates['position'] = $validated['position'];
        }
        if (isset($validated['content_json'])) {
            $normalized = $this->geminiService->validateSingleSection([
                'section_type' => $section->section_type,
                'section_title' => $updates['section_title'] ?? $section->section_title,
                'content_json' => $validated['content_json'],
            ], $section->section_type);
            $updates['content_json'] = $normalized['content_json'];
        }

        $section->update($updates);

        return response()->json(['section' => $section->fresh()]);
    }

    public function regenerate(Request $request, WebsiteSection $section): JsonResponse
    {
        $website = $section->website;
        $this->authorizeWebsiteOwner($request, $website);
        @set_time_limit(120);

        $validated = $request->validate([
            'instructions' => ['nullable', 'string', 'max:600'],
            'apply' => ['nullable', 'boolean'],
        ]);

        $log = AiGeneration::create([
            'website_id' => $website->id,
            'section_id' => $section->id,
            'prompt_summary' => "Regenerate {$section->section_type} section",
            'generation_status' => 'pending',
        ]);

        try {
            $proposed = $this->geminiService->regenerateWebsiteSection(
                $website,
                $section,
                (string) ($validated['instructions'] ?? '')
            );
        } catch (Throwable $e) {
            $log->update([
                'generation_status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 500),
            ]);

            return response()->json([
                'message' => $e->getMessage(),
            ], 424);
        }

        $log->update(['generation_status' => 'completed']);

        if ($validated['apply'] ?? false) {
            $section->update([
                'section_title' => $proposed['section_title'],
                'content_json' => $proposed['content_json'],
            ]);
        }

        return response()->json([
            'proposed' => $proposed,
            'section' => $section->fresh(),
        ]);
    }

    public function destroy(Request $request, WebsiteSection $section): JsonResponse
    {
        $website = $section->website;
        $this->authorizeWebsiteOwner($request, $website);

        $section->delete();

        return response()->json(['message' => 'Section removed.']);
    }

    private function authorizeWebsiteOwner(Request $request, ?Website $website): void
    {
        if (! $website || ! $website->business || (int) $website->business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }
    }
}
