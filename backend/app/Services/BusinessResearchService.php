<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ExtractedFact;
use App\Models\ResearchCandidate;
use App\Models\Source;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BusinessResearchService
{
    public const SINGLETON_CONFLICT_KEYS = [
        'business_name',
        'phone',
        'email',
        'address',
        'hours',
    ];

    public function __construct(
        private readonly SafeHttpClient $httpClient,
        private readonly DocumentExtractionService $documentExtractionService,
    ) {}

    /**
     * Research a business across provided links, uploaded documents, and public web search.
     *
     * @return array{
     *   sources: \Illuminate\Database\Eloquent\Collection,
     *   candidates: \Illuminate\Database\Eloquent\Collection,
     *   facts: \Illuminate\Database\Eloquent\Collection,
     *   conflicts: array<string, list<ExtractedFact>>,
     *   missing_fields: list<string>,
     *   ambiguous_matches: bool
     * }
     */
    public function research(Business $business): array
    {
        // 1. Process all pending URL sources (user-provided website, Google Business, social links)
        $urlSources = $business->sources()
            ->whereNotNull('source_url')
            ->whereIn('processing_status', ['pending', 'failed'])
            ->get();

        foreach ($urlSources as $source) {
            $this->processUrlSource($business, $source);
        }

        // 2. Run public web search to find public references & detect ambiguous same-name businesses
        $this->searchAndRecordCandidates($business);

        // 3. Recompute conflicts across all facts for this business
        $conflicts = $this->detectConflicts($business);

        // 4. Identify missing essential business info
        $missingFields = $this->identifyMissingFields($business);

        $candidates = $business->researchCandidates()->get();
        $ambiguousMatches = $candidates->where('selection_status', 'pending')->count() > 1;

        return [
            'sources' => $business->sources()->latest()->get(),
            'candidates' => $candidates,
            'facts' => $business->facts()->with('source')->get(),
            'conflicts' => $conflicts,
            'missing_fields' => $missingFields,
            'ambiguous_matches' => $ambiguousMatches,
        ];
    }

    public function processUrlSource(Business $business, Source $source): void
    {
        $url = (string) $source->source_url;
        if ($url === '') {
            return;
        }

        try {
            $result = $this->httpClient->fetch($url);
        } catch (Throwable $e) {
            $source->update([
                'processing_status' => 'failed',
                'status_message' => $e->getMessage(),
            ]);
            return;
        }

        if ($result['blocked']) {
            $source->update([
                'processing_status' => 'blocked_by_platform',
                'status_message' => $result['reason'] ?? 'Platform blocked automated access.',
            ]);
            return;
        }

        if (! $result['ok']) {
            $source->update([
                'processing_status' => 'failed',
                'status_message' => $result['reason'] ?? 'Could not fetch URL.',
            ]);
            return;
        }

        $plainText = $this->extractReadableTextAndMetadata($business, $source, $result['body']);

        $source->update([
            'extracted_text' => Str::limit($plainText, 50000, ''),
            'processing_status' => 'processed',
            'status_message' => 'Fetched and extracted public information.',
        ]);
    }

    public function detectConflicts(Business $business): array
    {
        $facts = $business->facts()
            ->where('verification_status', '!=', ExtractedFact::STATUS_REJECTED)
            ->get();

        $conflicts = [];

        foreach (self::SINGLETON_CONFLICT_KEYS as $key) {
            $keyFacts = $facts->where('fact_key', $key)->values();
            if ($keyFacts->count() <= 1) {
                continue;
            }

            $normalizedGroups = [];
            foreach ($keyFacts as $fact) {
                $norm = $this->normalizeForComparison($key, $fact->fact_value);
                $normalizedGroups[$norm][] = $fact;
            }

            if (count($normalizedGroups) > 1) {
                $hasVerified = $keyFacts->contains(
                    fn (ExtractedFact $f) => $f->verification_status === ExtractedFact::STATUS_VERIFIED
                );

                // If an unverified fact disagrees with a verified (or another unverified) fact, mark unverified/conflicting ones for owner decision
                foreach ($keyFacts as $fact) {
                    if ($fact->verification_status === ExtractedFact::STATUS_UNVERIFIED) {
                        $fact->update(['verification_status' => ExtractedFact::STATUS_CONFLICTING]);
                    } elseif (! $hasVerified && $fact->verification_status !== ExtractedFact::STATUS_CONFLICTING) {
                        $fact->update(['verification_status' => ExtractedFact::STATUS_CONFLICTING]);
                    }
                }

                $conflicts[$key] = $business->facts()
                    ->with('source')
                    ->where('fact_key', $key)
                    ->where('verification_status', '!=', ExtractedFact::STATUS_REJECTED)
                    ->get()
                    ->all();
            }
        }

        return $conflicts;
    }

    /**
     * @return list<string>
     */
    public function identifyMissingFields(Business $business): array
    {
        $verifiedKeys = $business->facts()
            ->where('verification_status', ExtractedFact::STATUS_VERIFIED)
            ->pluck('fact_key')
            ->unique()
            ->all();

        $requiredOrRecommended = [
            'description',
            'phone',
            'email',
            'address',
            'hours',
            'offering_with_price',
        ];

        $missing = [];
        foreach ($requiredOrRecommended as $key) {
            $hasBusinessCol = match ($key) {
                'description' => ! empty($business->description),
                'phone' => ! empty($business->phone),
                'email' => ! empty($business->email),
                'address' => ! empty($business->address),
                default => false,
            };

            if (! $hasBusinessCol && ! in_array($key, $verifiedKeys, true)) {
                $missing[] = $key;
            }
        }

        $hasImages = $business->sources()->where('source_type', 'image')->exists();
        if (! $hasImages) {
            $missing[] = 'photos';
        }

        return $missing;
    }

    private function searchAndRecordCandidates(Business $business): void
    {
        $query = trim($business->business_name . ' ' . $business->city . ' ' . $business->category);
        $results = $this->runWebSearch($query);

        if ($results === []) {
            return;
        }

        $webSource = $business->sources()->where('source_type', 'web_search')->first();
        if (! $webSource) {
            $webSource = Source::create([
                'business_id' => $business->id,
                'source_type' => 'web_search',
                'source_url' => null,
                'processing_status' => 'processed',
                'status_message' => 'Public web search completed for "' . $query . '".',
            ]);
        } else {
            $webSource->update([
                'processing_status' => 'processed',
                'status_message' => 'Public web search refreshed for "' . $query . '".',
            ]);
        }

        $combinedSnippets = [];

        foreach (array_slice($results, 0, 5) as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $url = trim((string) ($item['url'] ?? ''));
            $snippet = trim((string) ($item['snippet'] ?? ''));
            if ($title === '' || $url === '') {
                continue;
            }

            $domain = strtolower((string) parse_url($url, PHP_URL_HOST));
            $score = $this->scoreCandidateMatch($business, $title, $snippet, $domain);

            ResearchCandidate::updateOrCreate(
                [
                    'business_id' => $business->id,
                    'source_url' => Str::limit($url, 2048, ''),
                ],
                [
                    'candidate_name' => Str::limit($title, 250, ''),
                    'city' => $this->inferCityMatch($business->city, $title . ' ' . $snippet),
                    'category' => $business->category,
                    'domain' => $domain ?: null,
                    'snippet' => Str::limit($snippet, 1000, ''),
                    'match_score' => $score,
                ]
            );

            $combinedSnippets[] = $title . "\n" . $snippet;
        }

        if ($combinedSnippets !== []) {
            $joined = implode("\n\n", $combinedSnippets);
            $webSource->update(['extracted_text' => Str::limit($joined, 20000, '')]);
            $this->documentExtractionService->extractFactsFromText(
                $business,
                $webSource,
                $joined,
                'web_search'
            );
        }
    }

    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    protected function runWebSearch(string $query): array
    {
        $provider = (string) config('services.search.provider', 'duckduckgo');

        try {
            if ($provider === 'serper' && config('services.search.serper_api_key')) {
                $resp = Http::timeout(8)
                    ->withHeaders(['X-API-KEY' => config('services.search.serper_api_key')])
                    ->post('https://google.serper.dev/search', ['q' => $query, 'num' => 5]);

                if ($resp->successful()) {
                    $organic = $resp->json('organic', []);
                    return array_values(array_map(fn ($r) => [
                        'title' => (string) ($r['title'] ?? ''),
                        'url' => (string) ($r['link'] ?? ''),
                        'snippet' => (string) ($r['snippet'] ?? ''),
                    ], is_array($organic) ? $organic : []));
                }
            }

            if ($provider === 'google' && config('services.search.google_api_key') && config('services.search.google_cx')) {
                $resp = Http::timeout(8)->get('https://www.googleapis.com/customsearch/v1', [
                    'key' => config('services.search.google_api_key'),
                    'cx' => config('services.search.google_cx'),
                    'q' => $query,
                    'num' => 5,
                ]);

                if ($resp->successful()) {
                    $items = $resp->json('items', []);
                    return array_values(array_map(fn ($r) => [
                        'title' => (string) ($r['title'] ?? ''),
                        'url' => (string) ($r['link'] ?? ''),
                        'snippet' => (string) ($r['snippet'] ?? ''),
                    ], is_array($items) ? $items : []));
                }
            }

            // Default: public DuckDuckGo HTML search endpoint (no API key needed)
            $resp = Http::timeout(8)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; AIBuildsMyWebsite/1.0)',
                ])
                ->get('https://html.duckduckgo.com/html/', ['q' => $query]);

            if (! $resp->successful()) {
                return [];
            }

            return $this->parseDuckDuckGoHtml((string) $resp->body());
        } catch (Throwable $e) {
            Log::info('Web search skipped or failed gracefully', ['error' => $e->getMessage()]);
            return [];
        }
    }

    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    private function parseDuckDuckGoHtml(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML($html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new \DOMXPath($dom);
        $links = $xpath->query("//a[contains(@class, 'result__a')]");
        $snippets = $xpath->query("//a[contains(@class, 'result__snippet')] | //div[contains(@class, 'result__snippet')]");

        $results = [];
        if ($links === false) {
            return [];
        }

        foreach ($links as $i => $node) {
            $href = (string) $node->getAttribute('href');
            if (str_contains($href, 'uddg=')) {
                parse_str((string) parse_url($href, PHP_URL_QUERY), $qs);
                if (! empty($qs['uddg'])) {
                    $href = (string) $qs['uddg'];
                }
            }
            if (! preg_match('/^https?:\/\//i', $href)) {
                continue;
            }

            $snippetNode = ($snippets !== false && $snippets->item($i)) ? $snippets->item($i) : null;
            $results[] = [
                'title' => trim($node->textContent),
                'url' => $href,
                'snippet' => $snippetNode ? trim($snippetNode->textContent) : '',
            ];
        }

        return $results;
    }

    private function extractReadableTextAndMetadata(Business $business, Source $source, string $html): string
    {
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new \DOMXPath($dom);

        // Extract JSON-LD structured data if present
        $jsonLdNodes = $xpath->query("//script[@type='application/ld+json']");
        if ($jsonLdNodes !== false) {
            foreach ($jsonLdNodes as $node) {
                $decoded = json_decode(trim($node->textContent), true);
                if (is_array($decoded)) {
                    $this->extractFactsFromJsonLd($business, $source, $decoded);
                }
            }
        }

        // Remove scripts/styles before extracting visible text
        $removeNodes = $xpath->query('//script|//style|//noscript|//svg');
        if ($removeNodes !== false) {
            foreach ($removeNodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        $titleNode = $xpath->query('//title')->item(0);
        $title = $titleNode ? trim($titleNode->textContent) : '';

        $metaDescNode = $xpath->query("//meta[@name='description']")->item(0);
        $metaDesc = $metaDescNode ? trim((string) $metaDescNode->getAttribute('content')) : '';

        if ($metaDesc !== '' && strlen($metaDesc) >= 20) {
            $this->createUnverifiedFact($business, $source, 'description', $metaDesc, 'html_meta', 0.78);
        }

        $bodyText = $dom->textContent ?? '';
        $bodyText = preg_replace("/[ \t]+/", ' ', $bodyText) ?? $bodyText;
        $bodyText = preg_replace("/\n{2,}/", "\n", $bodyText) ?? $bodyText;
        $combined = trim($title . "\n" . $metaDesc . "\n" . $bodyText);

        $this->documentExtractionService->extractFactsFromText($business, $source, $combined, 'url_scrape');

        return $combined;
    }

    private function extractFactsFromJsonLd(Business $business, Source $source, array $data): void
    {
        $items = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : [$data];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (! empty($item['telephone']) && is_string($item['telephone'])) {
                $this->createUnverifiedFact($business, $source, 'phone', $item['telephone'], 'json_ld', 0.90);
            }
            if (! empty($item['email']) && is_string($item['email'])) {
                $this->createUnverifiedFact($business, $source, 'email', $item['email'], 'json_ld', 0.90);
            }
            if (! empty($item['description']) && is_string($item['description'])) {
                $this->createUnverifiedFact($business, $source, 'description', $item['description'], 'json_ld', 0.85);
            }
            if (! empty($item['address']) && is_array($item['address'])) {
                $addrParts = array_filter([
                    $item['address']['streetAddress'] ?? null,
                    $item['address']['addressLocality'] ?? null,
                    $item['address']['addressRegion'] ?? null,
                    $item['address']['postalCode'] ?? null,
                ]);
                if ($addrParts !== []) {
                    $this->createUnverifiedFact($business, $source, 'address', implode(', ', $addrParts), 'json_ld', 0.88);
                }
            }
            if (! empty($item['openingHours']) && is_string($item['openingHours'])) {
                $this->createUnverifiedFact($business, $source, 'hours', $item['openingHours'], 'json_ld', 0.88);
            } elseif (! empty($item['openingHours']) && is_array($item['openingHours'])) {
                $this->createUnverifiedFact($business, $source, 'hours', implode('; ', $item['openingHours']), 'json_ld', 0.88);
            }
        }
    }

    private function createUnverifiedFact(
        Business $business,
        Source $source,
        string $key,
        string $value,
        string $method,
        float $confidence
    ): void {
        $clean = Str::limit(trim($value), 500, '');
        if ($clean === '') {
            return;
        }

        $exists = ExtractedFact::query()
            ->where('business_id', $business->id)
            ->where('fact_key', $key)
            ->where('fact_value', $clean)
            ->exists();

        if (! $exists) {
            ExtractedFact::create([
                'business_id' => $business->id,
                'source_id' => $source->id,
                'fact_key' => $key,
                'fact_value' => $clean,
                'extraction_method' => $method,
                'verification_status' => ExtractedFact::STATUS_UNVERIFIED,
                'confidence' => $confidence,
            ]);
        }
    }

    private function scoreCandidateMatch(Business $business, string $title, string $snippet, string $domain): float
    {
        $haystack = strtolower($title . ' ' . $snippet . ' ' . $domain);
        $score = 0.25;

        $name = strtolower($business->business_name);
        if (str_contains($haystack, $name)) {
            $score += 0.35;
        }

        $city = strtolower($business->city);
        if ($city !== '' && str_contains($haystack, $city)) {
            $score += 0.25;
        }

        $category = strtolower($business->category);
        if ($category !== '' && str_contains($haystack, $category)) {
            $score += 0.15;
        }

        return min(1.0, round($score, 2));
    }

    private function inferCityMatch(string $expectedCity, string $text): ?string
    {
        if ($expectedCity !== '' && stripos($text, $expectedCity) !== false) {
            return $expectedCity;
        }

        return null;
    }

    private function normalizeForComparison(string $key, string $value): string
    {
        if ($key === 'phone') {
            $digits = preg_replace('/\D+/', '', $value) ?? $value;
            return strlen($digits) > 10 ? substr($digits, -10) : $digits;
        }

        return mb_strtolower(preg_replace('/\s+/', ' ', trim($value)) ?? trim($value));
    }
}
