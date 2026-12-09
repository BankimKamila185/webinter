<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ExtractedFact;
use App\Models\Website;
use App\Models\WebsiteSection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiService
{
    public function extractBusinessInformation(Business $business, string $rawText): array
    {
        $prompt = <<<PROMPT
Extract only factual business information explicitly present in the provided text for "{$business->business_name}" in {$business->city}.
Never invent or guess missing details. Return JSON with keys:
{
  "phone": string|null,
  "email": string|null,
  "address": string|null,
  "hours": string|null,
  "description": string|null,
  "offerings": [{"name": string, "price": string|null, "description": string|null}]
}

TEXT:
{$rawText}
PROMPT;

        $decoded = $this->callGeminiJson($prompt);

        return is_array($decoded) ? $decoded : [];
    }

    public function classifyBusiness(Business $business, array $verifiedFacts): array
    {
        $factsJson = json_encode($verifiedFacts, JSON_UNESCAPED_UNICODE);
        $prompt = <<<PROMPT
Classify this business into a category archetype and recommend the most appropriate website section types from:
["hero","about","services","products","menu","gallery","features","contact","location","footer"].
Do not include irrelevant sections (e.g., do not include "menu" unless it is food/hospitality).
Return JSON:
{
  "archetype": string,
  "recommended_sections": string[],
  "recommended_theme": "modern"|"minimal"|"professional"|"elegant"
}

Business: {$business->business_name} ({$business->category}) in {$business->city}
Verified facts: {$factsJson}
PROMPT;

        return $this->callGeminiJson($prompt);
    }

    public function identifyMissingInformation(Business $business, array $verifiedFacts): array
    {
        $factsJson = json_encode($verifiedFacts, JSON_UNESCAPED_UNICODE);
        $prompt = <<<PROMPT
Identify critical business facts missing for a complete website without inventing anything.
Return JSON:
{
  "missing_fields": string[],
  "questions_for_owner": string[]
}

Business: {$business->business_name} ({$business->category})
Verified facts: {$factsJson}
PROMPT;

        return $this->callGeminiJson($prompt);
    }

    public function detectConflictingFacts(array $factsList): array
    {
        $factsJson = json_encode($factsList, JSON_UNESCAPED_UNICODE);
        $prompt = <<<PROMPT
Inspect these extracted facts and identify any contradictions across sources (e.g. different phone numbers, addresses, or hours).
Return JSON:
{
  "conflicts": [{"fact_key": string, "values": string[], "reason": string}]
}

Facts: {$factsJson}
PROMPT;

        return $this->callGeminiJson($prompt);
    }

    /**
     * Generate a complete component-based website payload using ONLY verified facts.
     *
     * @return array{website_name: string, sections: list<array{section_type: string, section_title: string, content_json: array<string, mixed>}>}
     */
    public function generateWebsiteContent(
        Business $business,
        string $theme = 'modern',
        string $userInstructions = ''
    ): array {
        $context = $this->buildVerifiedContext($business);
        $contextJson = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $recommendedSections = $this->recommendedSectionsForCategory($business->category);
        $recommendedList = implode(', ', $recommendedSections);

        $prompt = <<<PROMPT
You are building a real small-business website for "{$business->business_name}" in {$business->city}.

STRICT GOLDEN RULE (MANDATORY):
1. NEVER INVENT FACTS. Use ONLY facts present in VERIFIED_CONTEXT below.
2. Do NOT fabricate phone numbers, emails, street addresses, operating hours, prices, menu items, services, customer reviews, testimonials, certifications, awards, or founding years.
3. If a detail (e.g., phone, email, address, hours, price) is null or absent in VERIFIED_CONTEXT, set that field to null or omit that item rather than guessing.
4. For images, ONLY use image IDs listed in VERIFIED_CONTEXT.uploaded_images (as "/api/sources/{id}/file" or image_source_id). If none exist, set image_source_id to null.
5. Output ONLY valid JSON (no markdown fences, no prose). Do not output raw HTML or JavaScript.

Choose sections appropriate for category "{$business->category}". Recommended baseline sections: {$recommendedList}.
Allowed section_type values: "hero", "about", "services", "products", "menu", "gallery", "features", "contact", "location", "footer".
Theme requested: "{$theme}".
Additional owner instructions: "{$userInstructions}".

Return JSON matching this exact structure:
{
  "website_name": string,
  "sections": [
    {
      "section_type": "hero"|"about"|"services"|"products"|"menu"|"gallery"|"features"|"contact"|"location"|"footer",
      "section_title": string,
      "content_json": {
        "heading": string,
        "subheading": string|null,
        "body": string|null,
        "cta_label": string|null,
        "cta_target": string|null,
        "phone": string|null,
        "email": string|null,
        "address": string|null,
        "hours": string|null,
        "items": [{"title": string, "description": string|null, "price": string|null}],
        "image_source_ids": number[],
        "source_fact_ids": number[]
      }
    }
  ]
}

VERIFIED_CONTEXT:
{$contextJson}
PROMPT;

        $decoded = $this->callGeminiJson($prompt);

        return $this->validateGeneratedContent($decoded, $business);
    }

    /**
     * Regenerate a single section while preserving all other sections.
     *
     * @return array{section_type: string, section_title: string, content_json: array<string, mixed>}
     */
    public function regenerateWebsiteSection(
        Website $website,
        WebsiteSection $section,
        string $userInstructions = ''
    ): array {
        $business = $website->business;
        $context = $this->buildVerifiedContext($business);
        $contextJson = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $currentSectionJson = json_encode([
            'section_type' => $section->section_type,
            'section_title' => $section->section_title,
            'content_json' => $section->content_json,
        ], JSON_UNESCAPED_UNICODE);

        $prompt = <<<PROMPT
Regenerate ONLY the "{$section->section_type}" section for "{$business->business_name}" ({$business->category}, {$business->city}) using theme "{$website->theme}".

STRICT GOLDEN RULE:
- NEVER invent phone numbers, emails, addresses, hours, prices, services, testimonials, awards, or history not in VERIFIED_CONTEXT.
- Keep section_type strictly equal to "{$section->section_type}".
- Return ONLY valid JSON with no HTML or JavaScript.

Owner instructions for this regeneration: "{$userInstructions}"
Current section content: {$currentSectionJson}

Return JSON:
{
  "section_type": "{$section->section_type}",
  "section_title": string,
  "content_json": {
    "heading": string,
    "subheading": string|null,
    "body": string|null,
    "cta_label": string|null,
    "cta_target": string|null,
    "phone": string|null,
    "email": string|null,
    "address": string|null,
    "hours": string|null,
    "items": [{"title": string, "description": string|null, "price": string|null}],
    "image_source_ids": number[],
    "source_fact_ids": number[]
  }
}

VERIFIED_CONTEXT:
{$contextJson}
PROMPT;

        $decoded = $this->callGeminiJson($prompt);

        return $this->validateSingleSection($decoded, $section->section_type);
    }

    /**
     * Strictly validate AI-returned website JSON before persistence.
     *
     * @return array{website_name: string, sections: list<array{section_type: string, section_title: string, content_json: array<string, mixed>}>}
     */
    public function validateGeneratedContent(array $payload, Business $business): array
    {
        if (! isset($payload['sections']) || ! is_array($payload['sections']) || $payload['sections'] === []) {
            throw new \RuntimeException('AI response did not include any valid website sections.');
        }

        $websiteName = isset($payload['website_name']) && is_string($payload['website_name']) && trim($payload['website_name']) !== ''
            ? trim($payload['website_name'])
            : $business->business_name;

        $validatedSections = [];
        foreach ($payload['sections'] as $rawSection) {
            if (! is_array($rawSection)) {
                continue;
            }
            $type = (string) ($rawSection['section_type'] ?? '');
            if (! in_array($type, WebsiteSection::ALLOWED_TYPES, true)) {
                continue;
            }
            $validatedSections[] = $this->validateSingleSection($rawSection, $type);
        }

        if ($validatedSections === []) {
            throw new \RuntimeException('AI response contained no valid recognized section types.');
        }

        return [
            'website_name' => mb_substr($websiteName, 0, 180),
            'sections' => $validatedSections,
        ];
    }

    /**
     * @return array{section_type: string, section_title: string, content_json: array<string, mixed>}
     */
    public function validateSingleSection(array $raw, string $expectedType): array
    {
        $type = (string) ($raw['section_type'] ?? $expectedType);
        if (! in_array($type, WebsiteSection::ALLOWED_TYPES, true)) {
            throw new \RuntimeException('Invalid section type returned by AI.');
        }

        $content = $raw['content_json'] ?? null;
        if (! is_array($content)) {
            throw new \RuntimeException('AI section missing content_json object.');
        }

        $title = isset($raw['section_title']) && is_string($raw['section_title']) && trim($raw['section_title']) !== ''
            ? trim($raw['section_title'])
            : ucfirst($type);

        $items = [];
        if (isset($content['items']) && is_array($content['items'])) {
            foreach ($content['items'] as $item) {
                if (! is_array($item) || empty($item['title']) || ! is_string($item['title'])) {
                    continue;
                }
                $items[] = [
                    'title' => $this->sanitizePlainText($item['title'], 160),
                    'description' => isset($item['description']) && is_string($item['description'])
                        ? $this->sanitizePlainText($item['description'], 600)
                        : null,
                    'price' => isset($item['price']) && is_string($item['price'])
                        ? $this->sanitizePlainText($item['price'], 60)
                        : null,
                ];
            }
        }

        $imageSourceIds = [];
        if (isset($content['image_source_ids']) && is_array($content['image_source_ids'])) {
            foreach ($content['image_source_ids'] as $id) {
                if (is_numeric($id)) {
                    $imageSourceIds[] = (int) $id;
                }
            }
        }

        $sourceFactIds = [];
        if (isset($content['source_fact_ids']) && is_array($content['source_fact_ids'])) {
            foreach ($content['source_fact_ids'] as $id) {
                if (is_numeric($id)) {
                    $sourceFactIds[] = (int) $id;
                }
            }
        }

        $cleanContent = [
            'heading' => isset($content['heading']) && is_string($content['heading']) && trim($content['heading']) !== ''
                ? $this->sanitizePlainText($content['heading'], 200)
                : $title,
            'subheading' => isset($content['subheading']) && is_string($content['subheading'])
                ? $this->sanitizePlainText($content['subheading'], 400)
                : null,
            'body' => isset($content['body']) && is_string($content['body'])
                ? $this->sanitizePlainText($content['body'], 2000)
                : null,
            'cta_label' => isset($content['cta_label']) && is_string($content['cta_label'])
                ? $this->sanitizePlainText($content['cta_label'], 80)
                : null,
            'cta_target' => isset($content['cta_target']) && is_string($content['cta_target'])
                ? $this->sanitizePlainText($content['cta_target'], 120)
                : null,
            'phone' => isset($content['phone']) && is_string($content['phone'])
                ? $this->sanitizePlainText($content['phone'], 60)
                : null,
            'email' => isset($content['email']) && is_string($content['email'])
                ? $this->sanitizePlainText($content['email'], 160)
                : null,
            'address' => isset($content['address']) && is_string($content['address'])
                ? $this->sanitizePlainText($content['address'], 400)
                : null,
            'hours' => isset($content['hours']) && is_string($content['hours'])
                ? $this->sanitizePlainText($content['hours'], 200)
                : null,
            'items' => $items,
            'image_source_ids' => array_values(array_unique($imageSourceIds)),
            'source_fact_ids' => array_values(array_unique($sourceFactIds)),
        ];

        return [
            'section_type' => $type,
            'section_title' => $this->sanitizePlainText($title, 120),
            'content_json' => $cleanContent,
        ];
    }

    /**
     * Build a verified-only context payload so Gemini cannot rely on unverified or rejected facts.
     *
     * @return array<string, mixed>
     */
    public function buildVerifiedContext(Business $business): array
    {
        $verifiedFacts = $business->facts()
            ->with('source:id,source_type,source_url,original_filename')
            ->where('verification_status', ExtractedFact::STATUS_VERIFIED)
            ->get()
            ->map(fn (ExtractedFact $f) => [
                'id' => $f->id,
                'key' => $f->fact_key,
                'value' => $f->fact_value,
                'source' => $f->source?->original_filename
                    ?? $f->source?->source_url
                    ?? $f->extraction_method,
            ])
            ->values()
            ->all();

        $uploadedImages = $business->sources()
            ->where('source_type', 'image')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'filename' => $s->original_filename,
            ])
            ->values()
            ->all();

        $documentExcerpts = $business->sources()
            ->whereIn('source_type', ['pdf', 'website', 'google_business', 'other_url'])
            ->whereNotNull('extracted_text')
            ->limit(3)
            ->get()
            ->map(fn ($s) => [
                'source_id' => $s->id,
                'type' => $s->source_type,
                'excerpt' => mb_substr((string) $s->extracted_text, 0, 1500),
            ])
            ->values()
            ->all();

        return [
            'business' => [
                'name' => $business->business_name,
                'city' => $business->city,
                'state' => $business->state,
                'country' => $business->country,
                'category' => $business->category,
                'description' => $business->description,
                'phone' => $business->phone,
                'email' => $business->email,
                'address' => $business->address,
            ],
            'verified_facts' => $verifiedFacts,
            'uploaded_images' => $uploadedImages,
            'verified_source_excerpts' => $documentExcerpts,
        ];
    }

    /**
     * @return list<string>
     */
    private function recommendedSectionsForCategory(string $category): array
    {
        $cat = strtolower($category);
        if (str_contains($cat, 'restaurant') || str_contains($cat, 'cafe') || str_contains($cat, 'bakery') || str_contains($cat, 'food')) {
            return ['hero', 'about', 'menu', 'gallery', 'contact', 'location', 'footer'];
        }
        if (str_contains($cat, 'clothing') || str_contains($cat, 'retail') || str_contains($cat, 'store') || str_contains($cat, 'shop') || str_contains($cat, 'boutique')) {
            return ['hero', 'about', 'products', 'gallery', 'contact', 'location', 'footer'];
        }

        return ['hero', 'about', 'services', 'features', 'contact', 'location', 'footer'];
    }

    private function callGeminiJson(string $prompt): array
    {
        $provider = strtolower(trim((string) config('services.ai_provider', 'auto')));
        $geminiKey = trim((string) config('services.gemini.api_key', ''));
        $mistralKey = trim((string) config('services.mistral.api_key', ''));

        if ($provider === 'mistral') {
            return $this->callMistralJson($prompt);
        }

        if ($geminiKey === '' && $mistralKey !== '' && $provider === 'auto') {
            return $this->callMistralJson($prompt);
        }

        if ($geminiKey === '') {
            throw new \RuntimeException('GEMINI_API_KEY is not configured in backend/.env.');
        }

        try {
            return $this->invokeGeminiWithFallback($prompt, $geminiKey);
        } catch (\RuntimeException $geminiError) {
            if ($provider === 'auto' && $mistralKey !== '') {
                Log::warning('Gemini failed; falling back to Mistral AI', [
                    'reason' => $geminiError->getMessage(),
                ]);
                return $this->callMistralJson($prompt);
            }
            throw $geminiError;
        }
    }

    private function invokeGeminiWithFallback(string $prompt, string $apiKey): array
    {
        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = (int) config('services.gemini.timeout', 45);

        $response = $this->postGeminiRequest($baseUrl, $model, $apiKey, $prompt, $timeout);

        if ($response->status() === 503) {
            if (! app()->runningUnitTests()) {
                usleep(750_000);
            }
            $response = $this->postGeminiRequest($baseUrl, $model, $apiKey, $prompt, $timeout);
        }

        if (in_array($response->status(), [404, 503], true)) {
            $primaryErrorResponse = $response;
            $fallbackModels = $this->discoverFallbackModels($baseUrl, $apiKey, $model);

            foreach (array_slice($fallbackModels, 0, 3) as $fallbackModel) {
                Log::info('Gemini primary model unavailable; trying fallback', [
                    'primary_model' => $model,
                    'fallback_model' => $fallbackModel,
                    'status' => $response->status(),
                ]);
                $candidateResp = $this->postGeminiRequest($baseUrl, $fallbackModel, $apiKey, $prompt, $timeout);
                if ($candidateResp->successful()) {
                    $response = $candidateResp;
                    break;
                }
                if ($candidateResp->status() !== 404) {
                    $response = $candidateResp;
                } elseif ($primaryErrorResponse->status() === 503) {
                    $response = $primaryErrorResponse;
                }
            }
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Gemini API rate limit reached. Please wait a moment and try again.');
        }

        if (! $response->successful()) {
            $errMsg = $response->json('error.message');
            Log::error('Gemini API returned non-2xx status', [
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);
            $detail = is_string($errMsg) && trim($errMsg) !== '' ? ': ' . trim($errMsg) : '.';
            throw new \RuntimeException('Gemini API request failed with HTTP ' . $response->status() . $detail);
        }

        $rawText = (string) $response->json('candidates.0.content.parts.0.text', '');
        return $this->decodeAiJsonText($rawText, 'Gemini');
    }

    private function callMistralJson(string $prompt): array
    {
        $apiKey = trim((string) config('services.mistral.api_key', ''));
        if ($apiKey === '') {
            throw new \RuntimeException('MISTRAL_API_KEY is not configured in backend/.env.');
        }

        $model = (string) config('services.mistral.model', 'mistral-small-latest');
        $baseUrl = rtrim((string) config('services.mistral.base_url', 'https://api.mistral.ai/v1'), '/');
        $timeout = (int) config('services.mistral.timeout', 45);

        try {
            $response = Http::timeout($timeout)
                ->withToken($apiKey)
                ->acceptJson()
                ->post("{$baseUrl}/chat/completions", [
                    'model' => $model,
                    'temperature' => 0.2,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);
        } catch (Throwable $e) {
            Log::error('Mistral HTTP request exception', ['error' => $e->getMessage()]);
            throw new \RuntimeException('Failed to connect to Mistral API: ' . $e->getMessage());
        }

        if ($response->status() === 429) {
            throw new \RuntimeException('Mistral API rate limit reached. Please wait a moment and try again.');
        }

        if (! $response->successful()) {
            $errMsg = $response->json('message') ?? $response->json('error.message');
            Log::error('Mistral API returned non-2xx status', [
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);
            $detail = is_string($errMsg) && trim($errMsg) !== '' ? ': ' . trim($errMsg) : '.';
            throw new \RuntimeException('Mistral API request failed with HTTP ' . $response->status() . $detail);
        }

        $rawText = (string) $response->json('choices.0.message.content', '');
        return $this->decodeAiJsonText($rawText, 'Mistral');
    }

    private function decodeAiJsonText(string $rawText, string $providerLabel): array
    {
        if (trim($rawText) === '') {
            throw new \RuntimeException("{$providerLabel} returned an empty response.");
        }

        // Strip accidental markdown code fences if present
        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($rawText)) ?? trim($rawText);
        $decoded = json_decode($cleanJson, true);

        if (! is_array($decoded)) {
            Log::warning("{$providerLabel} returned invalid JSON", ['sample' => mb_substr($cleanJson, 0, 300)]);
            throw new \RuntimeException("{$providerLabel} returned malformed JSON that failed validation.");
        }

        return $decoded;
    }

    private function postGeminiRequest(
        string $baseUrl,
        string $model,
        string $apiKey,
        string $prompt,
        int $timeout
    ): \Illuminate\Http\Client\Response {
        $endpoint = "{$baseUrl}/models/{$model}:generateContent";

        try {
            return Http::timeout($timeout)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'x-goog-api-key' => $apiKey,
                ])
                ->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $prompt]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
        } catch (Throwable $e) {
            Log::error('Gemini HTTP request exception', ['error' => $e->getMessage()]);
            throw new \RuntimeException('Failed to connect to Gemini API: ' . $e->getMessage());
        }
    }

    /**
     * Discover active generateContent-capable Gemini models for the user's API key.
     *
     * @return list<string>
     */
    private function discoverFallbackModels(string $baseUrl, string $apiKey, string $excludeModel): array
    {
        $baseline = ['gemini-3.5-flash-lite'];
        $cacheKey = 'gemini_available_models_' . substr(hash('sha256', $apiKey), 0, 12);

        $discovered = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($baseUrl, $apiKey) {
            try {
                $resp = Http::timeout(8)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->get("{$baseUrl}/models");

                if (! $resp->successful()) {
                    return [];
                }

                $models = $resp->json('models', []);
                if (! is_array($models)) {
                    return [];
                }

                $flash = [];
                $other = [];
                foreach ($models as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $name = (string) ($item['name'] ?? '');
                    $short = str_starts_with($name, 'models/') ? substr($name, 7) : $name;
                    $methods = $item['supportedGenerationMethods'] ?? [];
                    if (
                        ! is_array($methods)
                        || ! in_array('generateContent', $methods, true)
                        || ! str_starts_with($short, 'gemini-')
                        || str_contains($short, 'embedding')
                        || str_contains($short, 'tts')
                        || str_contains($short, 'image')
                    ) {
                        continue;
                    }
                    if (str_contains($short, 'flash')) {
                        $flash[] = $short;
                    } else {
                        $other[] = $short;
                    }
                }

                // Prefer newest flash models first, then other text models
                rsort($flash);
                rsort($other);

                return array_values(array_merge($flash, $other));
            } catch (Throwable) {
                return [];
            }
        });

        $merged = array_values(array_unique(array_merge(
            $excludeModel !== 'gemini-3.5-flash-lite' ? $baseline : [],
            is_array($discovered) ? $discovered : []
        )));

        return array_values(array_filter($merged, fn (string $m) => $m !== $excludeModel));
    }

    private function sanitizePlainText(string $value, int $maxLength): string
    {
        $stripped = strip_tags($value);
        $normalized = preg_replace("/[ \t]+/", ' ', trim($stripped)) ?? trim($stripped);

        return mb_substr($normalized, 0, $maxLength);
    }
}
