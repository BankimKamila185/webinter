# Architecture & Product Decisions (`DECISIONS.md`)

## 1. Key Technology & Architecture Choices

- **Laravel 13 + MySQL 8+ REST API + React (Vite + TypeScript + Tailwind CSS):**
  - Chosen to enforce a strict separation between the public/client UI and server-side secrets (`GEMINI_API_KEY`, file storage, database credentials).
  - MySQL persists normalized relational data across `users`, `businesses`, `sources`, `extracted_facts`, `research_candidates`, `websites`, `website_sections`, `website_versions`, and `ai_generations` with foreign-key constraints and indexes.
- **Sanctum SPA Stateful Cookie Authentication (No `localStorage` Tokens):**
  - The React SPA connects via Vite's same-origin proxy (`/api` and `/sanctum` -> `127.0.0.1:8000`) using `HttpOnly`, `SameSite=Lax` encrypted cookies and Laravel CSRF tokens (`X-XSRF-TOKEN`).
  - Keeping credentials out of `localStorage` protects session state against XSS token exfiltration.
- **Component-Based Website Rendering (No Raw AI HTML/JS):**
  - Instead of letting an LLM output arbitrary HTML or `<script>` tags, Gemini returns structured JSON mapped strictly to 10 vetted React components (`hero`, `about`, `services`, `products`, `menu`, `gallery`, `features`, `contact`, `location`, `footer`) across 4 themes (`modern`, `minimal`, `professional`, `elegant`).
  - All AI text fields are stripped of tags and length-bounded during validation before saving.

---

## 2. AI Model & Golden Rule Strategy

- **Model:** `gemini-3.5-flash-lite` via the official Google Gemini REST API (`x-goog-api-key` header, `responseMimeType: application/json`, `temperature: 0.2`), with automatic fallback to **Mistral AI** (`mistral-small-latest` using `response_format: json_object`) when `MISTRAL_API_KEY` is configured and Gemini hits temporary `429`/`503` limits. Chosen for fast structured JSON generation and free-tier reliability.
- **Never Invent Facts:**
  - `GeminiService::buildVerifiedContext()` passes **only** `extracted_facts` where `verification_status = 'verified'` and real uploaded image IDs. Unverified, conflicting, or rejected facts are excluded.
  - Prompts explicitly forbid fabricating phone numbers, emails, addresses, operating hours, prices, reviews, testimonials, certifications, or awards. Missing values remain `null` and the UI displays an honest prompt to upload/confirm them.
- **Safe Regeneration & Error Handling:**
  - If Gemini returns HTTP 429/5xx, times out, or emits invalid JSON/schema, `GeminiService` throws before any database write occurs—preserving existing website sections untouched and logging the failure in `ai_generations`.

---

## 3. Edge Cases & Source Verification Strategy

- **Conflicting Sources (e.g., two phone numbers):**
  - `BusinessResearchService::detectConflicts()` normalizes singleton keys (`business_name`, `phone`, `email`, `address`, `hours`) across all sources. When non-identical values exist, conflicting facts are flagged `conflicting`, generation/publishing is blocked until resolved, and the owner chooses the authoritative value in the UI.
- **Several Businesses With the Same Name:**
  - Web search results are scored against `business_name`, `city`, and `category` and saved in `research_candidates`. When multiple pending candidates exist, the owner confirms which match belongs to their business (or rejects all) before importing facts from that URL.
- **Social Sites That Block Scraping:**
  - `SafeHttpClient` detects walled-garden social hosts (`instagram.com`, `facebook.com`, `linkedin.com`, `x.com`) as well as HTTP `401/403/429` or bot-challenge pages, and marks the source `blocked_by_platform` with a clear prompt for manual entry/PDF upload—never bypassing protections or pretending blocked pages were read.
- **SSRF & Upload Hardening:**
  - External URL fetching validates `http`/`https`, resolves DNS before each request and manual redirect hop, and rejects loopback/private/link-local/reserved IPs (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.0.0/16`, IPv6 private ranges).
  - File uploads validate extension, `finfo` MIME type, magic-byte file headers, and 10 MB size cap, rename to UUIDs, and store outside the webroot (`storage/app/private/business_uploads/`).

---

## 4. What Was Intentionally Cut for MVP

- **Background Queue Workers for Research/Generation:** Research and Gemini generation run synchronously on the HTTP request for simplicity and instant demo feedback; moving them to Laravel Queues (`jobs` table) is straightforward for high-traffic production.
- **Custom Domain Mapping & SSL Provisioning:** Public sites are served under `/sites/{slug}` rather than custom DNS `CNAME` routing.
- **OCR for Scanned Image-Only PDFs:** `smalot/pdfparser` extracts embedded text from digital PDFs; scanned image PDFs are detected cleanly (`manual_input_required`) rather than bundling Tesseract OCR.
- **OAuth / MFA & Antivirus Scanning:** Deferred for MVP (documented with `TODO(security)` comments in code).

---

## 5. What's Next

1. Dispatch `BusinessResearchService` and `GeminiService` jobs via Laravel Horizon / database queue with WebSocket or polling progress updates.
2. Add OCR / Gemini multimodal extraction for scanned image-only menu PDFs and storefront photos.
3. Add version rollback UI leveraging the `website_versions` snapshots already stored on every publish.
4. Support custom domain binding, OpenGraph SEO tags per published site, and automated contact-form lead capture in MySQL.
