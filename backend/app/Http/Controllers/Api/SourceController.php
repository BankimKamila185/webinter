<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Source;
use App\Models\Website;
use App\Services\DocumentExtractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SourceController extends Controller
{
    public function __construct(
        private readonly DocumentExtractionService $documentExtractionService,
    ) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        return response()->json([
            'sources' => $business->sources()->latest()->get(),
        ]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $this->authorizeOwner($request, $business);

        $validated = $request->validate([
            'links' => ['nullable', 'array', 'max:12'],
            'links.*.source_type' => [
                'required_with:links',
                'string',
                Rule::in(['instagram', 'facebook', 'linkedin', 'google_business', 'website', 'other_url']),
            ],
            'links.*.source_url' => ['required_with:links', 'url:http,https', 'max:2048'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $createdSources = [];

        foreach ($validated['links'] ?? [] as $link) {
            $url = trim($link['source_url']);
            $existing = Source::query()
                ->where('business_id', $business->id)
                ->where('source_type', $link['source_type'])
                ->where('source_url', $url)
                ->first();

            if ($existing) {
                $createdSources[] = $existing;
                continue;
            }

            $createdSources[] = Source::create([
                'business_id' => $business->id,
                'source_type' => $link['source_type'],
                'source_url' => $url,
                'processing_status' => 'pending',
                'status_message' => 'Queued for business research.',
            ]);
        }

        foreach ($request->file('files', []) as $uploadedFile) {
            try {
                $createdSources[] = $this->documentExtractionService->storeAndProcessUpload($business, $uploadedFile);
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }
        }

        return response()->json([
            'sources' => $createdSources,
            'business' => $business->fresh(['sources', 'facts.source']),
        ], 201);
    }

    public function serveFile(Request $request, Source $source): BinaryFileResponse
    {
        $business = $source->business;
        if (! $business || (int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }

        return $this->streamPrivateSourceFile($source);
    }

    public function servePublicMedia(string $slug, Source $source): BinaryFileResponse
    {
        $website = Website::query()
            ->where('slug', $slug)
            ->where('status', Website::STATUS_PUBLISHED)
            ->firstOrFail();

        if ((int) $source->business_id !== (int) $website->business_id || $source->source_type !== 'image') {
            abort(404);
        }

        return $this->streamPrivateSourceFile($source, true);
    }

    public function destroy(Request $request, Source $source): JsonResponse
    {
        $business = $source->business;
        if (! $business || (int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'Unauthorized.');
        }

        if ($source->file_path && Storage::disk('local')->exists($source->file_path)) {
            Storage::disk('local')->delete($source->file_path);
        }

        $source->delete();

        return response()->json(['message' => 'Source removed.']);
    }

    private function streamPrivateSourceFile(Source $source, bool $inlineImagesOnly = false): BinaryFileResponse
    {
        if (! $source->file_path || ! Storage::disk('local')->exists($source->file_path)) {
            abort(404, 'File not found.');
        }

        $baseDir = realpath(Storage::disk('local')->path('business_uploads'));
        $fullPath = realpath(Storage::disk('local')->path($source->file_path));

        if ($baseDir === false || $fullPath === false || ! str_starts_with($fullPath, $baseDir . DIRECTORY_SEPARATOR)) {
            abort(403, 'Invalid file path.');
        }

        $mime = $source->mime_type ?: 'application/octet-stream';
        $isSafeImage = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true);
        $disposition = ($inlineImagesOnly || ($isSafeImage && request()->boolean('inline')))
            ? 'inline'
            : 'attachment';

        $filename = basename($source->original_filename ?: 'document');

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition . '; filename="' . addslashes($filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeOwner(Request $request, Business $business): void
    {
        if ((int) $business->user_id !== (int) $request->user()->id) {
            abort(403, 'You do not have permission to access this business.');
        }
    }
}
