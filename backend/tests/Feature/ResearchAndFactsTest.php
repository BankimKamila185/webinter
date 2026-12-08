<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\ExtractedFact;
use App\Models\ResearchCandidate;
use App\Models\Source;
use App\Models\User;
use App\Services\SafeHttpClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResearchAndFactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_social_sites_blocking_scraping_are_flagged_honestly(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Bombay Threads',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Clothing & Boutique',
        ]);

        Source::create([
            'business_id' => $business->id,
            'source_type' => 'instagram',
            'source_url' => 'https://www.instagram.com/bombaythreads',
            'processing_status' => 'pending',
        ]);

        Http::fake([
            'html.duckduckgo.com/*' => Http::response('', 200),
        ]);

        $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/research')
            ->assertOk();

        $this->assertDatabaseHas('sources', [
            'business_id' => $business->id,
            'source_type' => 'instagram',
            'processing_status' => 'blocked_by_platform',
        ]);
    }

    public function test_ssrf_blocks_private_and_loopback_urls(): void
    {
        $client = new SafeHttpClient();

        $this->expectException(\InvalidArgumentException::class);
        $client->assertSafePublicUrl('http://127.0.0.1:8000/api/health');
    }

    public function test_ssrf_blocks_metadata_ip(): void
    {
        $client = new SafeHttpClient();

        $this->expectException(\InvalidArgumentException::class);
        $client->assertSafePublicUrl('http://169.254.169.254/latest/meta-data/');
    }

    public function test_conflicting_facts_are_detected_and_resolved_by_owner(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Malad Dental Care',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Healthcare & Clinic',
            'phone' => '9876543210',
        ]);

        $src1 = Source::create([
            'business_id' => $business->id,
            'source_type' => 'pdf',
            'original_filename' => 'brochure.pdf',
            'processing_status' => 'processed',
        ]);
        $src2 = Source::create([
            'business_id' => $business->id,
            'source_type' => 'website',
            'source_url' => 'https://maladdental.example.com',
            'processing_status' => 'processed',
        ]);

        $fact1 = ExtractedFact::create([
            'business_id' => $business->id,
            'source_id' => $src1->id,
            'fact_key' => 'phone',
            'fact_value' => '9876543210',
            'extraction_method' => 'pdf_parser',
            'verification_status' => ExtractedFact::STATUS_UNVERIFIED,
            'confidence' => 0.85,
        ]);

        $fact2 = ExtractedFact::create([
            'business_id' => $business->id,
            'source_id' => $src2->id,
            'fact_key' => 'phone',
            'fact_value' => '9876543211',
            'extraction_method' => 'url_scrape',
            'verification_status' => ExtractedFact::STATUS_UNVERIFIED,
            'confidence' => 0.85,
        ]);

        $res = $this->actingAs($user)->getJson('/api/businesses/' . $business->id . '/facts')
            ->assertOk();

        $this->assertArrayHasKey('phone', $res->json('conflicts'));
        $this->assertContains('hours', $res->json('missing_fields'));
        $this->assertContains('photos', $res->json('missing_fields'));

        // Owner selects fact2
        $this->actingAs($user)->putJson('/api/facts/' . $fact2->id . '/verify')
            ->assertOk()
            ->assertJsonPath('conflicts', []);

        $this->assertDatabaseHas('extracted_facts', [
            'id' => $fact2->id,
            'verification_status' => ExtractedFact::STATUS_VERIFIED,
        ]);
        $this->assertDatabaseHas('extracted_facts', [
            'id' => $fact1->id,
            'verification_status' => ExtractedFact::STATUS_REJECTED,
        ]);
        $this->assertDatabaseHas('businesses', [
            'id' => $business->id,
            'phone' => '9876543211',
        ]);
    }

    public function test_duplicate_business_name_candidates_can_be_selected_by_owner(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Lotus Bakery',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
        ]);

        $cand1 = ResearchCandidate::create([
            'business_id' => $business->id,
            'candidate_name' => 'Lotus Bakery — Mumbai',
            'city' => 'Mumbai',
            'domain' => 'lotusbakerymumbai.example.com',
            'source_url' => null,
            'match_score' => 0.90,
            'selection_status' => 'pending',
        ]);

        $cand2 = ResearchCandidate::create([
            'business_id' => $business->id,
            'candidate_name' => 'Lotus Bakery — Pune',
            'city' => null,
            'domain' => 'lotusbakerypune.example.com',
            'source_url' => null,
            'match_score' => 0.55,
            'selection_status' => 'pending',
        ]);

        $this->actingAs($user)->postJson(
            '/api/businesses/' . $business->id . '/candidates/' . $cand1->id . '/select',
            ['action' => 'select']
        )->assertOk();

        $this->assertDatabaseHas('research_candidates', [
            'id' => $cand1->id,
            'selection_status' => 'selected',
        ]);
        $this->assertDatabaseHas('research_candidates', [
            'id' => $cand2->id,
            'selection_status' => 'rejected',
        ]);
    }
}
