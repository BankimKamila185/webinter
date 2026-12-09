# AI Builds My Website

An AI-powered website builder built with **Laravel + MySQL + React (Vite + TypeScript + Tailwind CSS) + Google Gemini API** for small business owners.

A business owner provides whatever they already have—business name and city, social or Google Business links, existing website URL, PDF brochures/price lists, and photos—and the application:
1. Researches public web sources and parses uploaded PDFs.
2. Extracts structured facts and tracks every claim back to its source (`extracted_facts`).
3. Surfaces duplicate/ambiguous business matches, missing details, and conflicting facts (e.g., disagreeing phone numbers) for owner confirmation.
4. Generates a component-based website using **Google Gemini** strictly from verified facts (**Golden Rule: never invent facts**).
5. Provides a visual 3-pane editor with section reordering, theme switching, and single-section AI regeneration with accept/reject preview.
6. Publishes the finished website to a public, unauthenticated URL (`/sites/{slug}`) backed by MySQL version snapshots.

---

## Tech Stack

- **Backend:** PHP 8.2+ (tested on 8.6), Laravel 13, Laravel Sanctum (SPA stateful cookie + CSRF authentication), `smalot/pdfparser`
- **Database:** MySQL 8+ (Eloquent ORM, foreign keys, indexes, JSON columns)
- **Frontend:** React 19, Vite, TypeScript, Tailwind CSS v4, React Router, Axios, Lucide React
- **AI:** Google Gemini API (`gemini-3.5-flash-lite` via REST `generateContent` with `responseMimeType: application/json`) + optional **Mistral AI** (`mistral-small-latest`) primary/fallback support

---

## Prerequisites

- PHP `>= 8.2` with `pdo_mysql`, `fileinfo`, `mbstring`, `dom`, `xml` extensions
- Composer `>= 2.6`
- Node.js `>= 20` and npm
- MySQL `>= 8.0`
- A Google Gemini API key (free tier available in Google AI Studio)

---

## Setup & Installation

### 1. Clone and Configure Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Edit `backend/.env` with your local MySQL credentials and Gemini API key:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ai_website_builder
DB_USERNAME=your_mysql_user
DB_PASSWORD=your_mysql_password

GEMINI_API_KEY=your_gemini_api_key_here
GEMINI_MODEL=gemini-3.5-flash-lite

# Optional Mistral AI primary or fallback (when Gemini hits 429/503)
AI_PROVIDER=auto
MISTRAL_API_KEY=
MISTRAL_MODEL=mistral-small-latest
```

Create the MySQL database (recommended least-privilege user):

```sql
CREATE DATABASE IF NOT EXISTS ai_website_builder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Run database migrations:

```bash
php artisan migrate
```

### 2. Configure Frontend

```bash
cd ../frontend
npm install
```

Vite is configured (`frontend/vite.config.ts`) to proxy `/api` and `/sanctum` requests to `http://127.0.0.1:8000` so Sanctum `HttpOnly` session cookies and CSRF tokens work seamlessly on `http://127.0.0.1:5173`.

---

## Running Locally

Start the Laravel backend (bind to `127.0.0.1`):

```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

Start the Vite frontend dev server:

```bash
cd frontend
npm run dev
```

Open `http://127.0.0.1:5173` in your browser.

---

## Core REST API Endpoints

### Authentication (Sanctum SPA)
- `GET /sanctum/csrf-cookie` — Initialize CSRF cookie
- `POST /api/register` — Register user (`name`, `email`, `password`, `password_confirmation`)
- `POST /api/login` — Authenticate user
- `POST /api/logout` — Revoke session/token
- `GET /api/user` — Fetch authenticated user
- `PUT /api/user/profile` — Update user name
- `PUT /api/user/password` — Change password

### Dashboard & Businesses
- `GET /api/dashboard` — Stats, businesses, websites, recent AI activity
- `POST /api/businesses` — Create business and seed owner-verified facts
- `GET /api/businesses` — List user's businesses
- `GET /api/businesses/{id}` — Show business with sources, facts, candidates, websites
- `PUT /api/businesses/{id}` — Update business details
- `DELETE /api/businesses/{id}` — Delete business and private uploads

### Sources, Uploads & Research
- `POST /api/businesses/{id}/sources` — Attach URLs and/or upload PDF/image files
- `GET /api/businesses/{id}/sources` — List sources
- `GET /api/sources/{id}/file` — Stream private uploaded file to authorized owner
- `DELETE /api/sources/{id}` — Remove source
- `POST /api/businesses/{id}/research` — Run SSRF-safe web & URL research + conflict scan
- `POST /api/businesses/{id}/candidates/{candidateId}/select` — Confirm/reject ambiguous search match

### Facts & Conflict Resolution
- `GET /api/businesses/{id}/facts` — List facts, active conflicts, missing fields, candidates
- `POST /api/businesses/{id}/facts` — Add owner-confirmed verified fact
- `PUT /api/facts/{id}/verify` — Verify fact (resolves singleton conflicts)
- `PUT /api/facts/{id}/reject` — Reject fact

### Websites, Sections & Publishing
- `POST /api/businesses/{id}/generate` — Generate website sections with Gemini AI
- `GET /api/websites` — List user's websites
- `GET /api/websites/{id}` — Show website with sections & versions
- `PUT /api/websites/{id}` — Update website name, theme, slug, section order
- `DELETE /api/websites/{id}` — Delete website
- `POST /api/websites/{id}/sections` — Add a section
- `PUT /api/sections/{id}` — Edit section content/title
- `POST /api/sections/{id}/regenerate` — Regenerate single section with Gemini AI
- `DELETE /api/sections/{id}` — Remove section
- `POST /api/websites/{id}/publish` — Snapshot version & publish to `/sites/{slug}`
- `POST /api/websites/{id}/unpublish` — Revert website to draft
- `GET /api/public/sites/{slug}` — Public unauthenticated endpoint (published sites only)

A ready-to-import Postman collection is included in `postman/AI_Builds_My_Website.postman_collection.json`.

---

## Testing

### Backend (PHPUnit)

```bash
cd backend
php artisan test
```

Covers authentication, business ownership authorization, PDF upload/magic-byte validation & text extraction, SSRF URL blocking, social platform block handling, duplicate business candidate disambiguation, conflict detection/resolution, Gemini failure & invalid JSON safety, website generation, single-section regeneration, duplicate slug disambiguation, and public/draft publishing isolation.

### Frontend TypeScript & Production Build

```bash
cd frontend
npm run build
```

---

## Note on External Credentials

- Live Gemini generation (`/api/businesses/{id}/generate` and `/api/sections/{id}/regenerate`) requires a valid `GEMINI_API_KEY` in `backend/.env`.
- Optional paid web search providers (`SERPER_API_KEY` or `GOOGLE_SEARCH_API_KEY` + `GOOGLE_SEARCH_CX`) can be configured via `SEARCH_PROVIDER`; by default, public DuckDuckGo HTML search is used without requiring an API key.
- Automated PHPUnit tests mock Gemini and external search HTTP responses via Laravel `Http::fake()` so the entire test suite runs deterministically offline without exposing keys.
