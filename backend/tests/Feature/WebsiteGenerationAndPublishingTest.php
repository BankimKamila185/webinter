<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\ExtractedFact;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteGenerationAndPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.api_key' => 'test-gemini-key']);
    }

    public function test_generate_website_with_gemini_edit_regenerate_publish_and_unpublish(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Malad Roast House',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
            'phone' => '+91 98200 55443',
        ]);

        ExtractedFact::create([
            'business_id' => $business->id,
            'fact_key' => 'phone',
            'fact_value' => '+91 98200 55443',
            'extraction_method' => 'owner_input',
            'verification_status' => ExtractedFact::STATUS_VERIFIED,
            'confidence' => 1.0,
        ]);

        $geminiPayload = [
            'website_name' => 'Malad Roast House',
            'sections' => [
                [
                    'section_type' => 'hero',
                    'section_title' => 'Hero',
                    'content_json' => [
                        'heading' => 'Malad Roast House',
                        'subheading' => 'Specialty coffee in Mumbai',
                        'body' => null,
                        'cta_label' => 'Contact Us',
                        'cta_target' => '#contact',
                        'items' => [],
                        'image_source_ids' => [],
                        'source_fact_ids' => [],
                    ],
                ],
                [
                    'section_type' => 'contact',
                    'section_title' => 'Contact',
                    'content_json' => [
                        'heading' => 'Visit or Call',
                        'phone' => '+91 98200 55443',
                        'email' => null,
                        'address' => null,
                        'hours' => null,
                        'items' => [],
                        'image_source_ids' => [],
                        'source_fact_ids' => [],
                    ],
                ],
            ],
        ];

        $regenPayload = [
            'section_type' => 'hero',
            'section_title' => 'Hero Updated',
            'content_json' => [
                'heading' => 'Malad Roast House — Mumbai',
                'subheading' => 'Freshly brewed coffee and cafe fare.',
                'body' => null,
                'cta_label' => 'Visit Us',
                'cta_target' => '#contact',
                'items' => [],
                'image_source_ids' => [],
                'source_fact_ids' => [],
            ],
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($geminiPayload)]]]]]], 200)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($regenPayload)]]]]]], 200),
        ]);

        // 1. Generate website
        $genRes = $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate', [
            'theme' => 'minimal',
        ]);
        $genRes->assertCreated()
            ->assertJsonPath('website.slug', 'malad-roast-house-mumbai')
            ->assertJsonPath('website.status', 'draft');

        $websiteId = $genRes->json('website.id');
        $heroId = $genRes->json('website.sections.0.id');
        $contactId = $genRes->json('website.sections.1.id');

        // Draft must NOT be accessible publicly
        $this->getJson('/api/public/sites/malad-roast-house-mumbai')->assertNotFound();

        // 2. Edit section
        $this->actingAs($user)->putJson('/api/sections/' . $contactId, [
            'section_title' => 'Get in Touch',
            'content_json' => [
                'heading' => 'Call Us Today',
                'phone' => '+91 98200 55443',
            ],
        ])->assertOk()
            ->assertJsonPath('section.content_json.heading', 'Call Us Today');

        // 3. Regenerate single section (does not overwrite other sections)
        $regenRes = $this->actingAs($user)->postJson('/api/sections/' . $heroId . '/regenerate', [
            'instructions' => 'Include city in heading',
            'apply' => true,
        ]);
        $regenRes->assertOk()
            ->assertJsonPath('section.content_json.heading', 'Malad Roast House — Mumbai');

        $this->assertDatabaseHas('website_sections', [
            'id' => $contactId,
            'section_title' => 'Get in Touch',
        ]);

        // 4. Publish and access public URL without auth
        $this->actingAs($user)->postJson('/api/websites/' . $websiteId . '/publish')
            ->assertOk()
            ->assertJsonPath('website.status', 'published');

        $this->assertDatabaseHas('website_versions', [
            'website_id' => $websiteId,
            'version_number' => 1,
        ]);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/sites/malad-roast-house-mumbai')
            ->assertOk()
            ->assertJsonPath('website.website_name', 'Malad Roast House');

        // 5. Unpublish makes public URL return 404 again
        $this->actingAs($user)->postJson('/api/websites/' . $websiteId . '/unpublish')
            ->assertOk()
            ->assertJsonPath('website.status', 'draft');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/sites/malad-roast-house-mumbai')->assertNotFound();
    }

    public function test_duplicate_slugs_are_uniquely_disambiguated(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Apex Studio',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Consulting',
        ]);

        $payload = [
            'website_name' => 'Apex Studio',
            'sections' => [
                [
                    'section_type' => 'hero',
                    'section_title' => 'Hero',
                    'content_json' => ['heading' => 'Apex Studio'],
                ],
            ],
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]],
            ], 200),
        ]);

        $first = $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate');
        $second = $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate');

        $first->assertCreated()->assertJsonPath('website.slug', 'apex-studio-mumbai');
        $second->assertCreated()->assertJsonPath('website.slug', 'apex-studio-mumbai-2');
    }

    public function test_gemini_api_failure_and_invalid_json_do_not_overwrite_existing_sections(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Safe Haven Yoga',
            'city' => 'Bengaluru',
            'country' => 'India',
            'category' => 'Salon & Wellness',
        ]);

        $website = Website::create([
            'business_id' => $business->id,
            'website_name' => 'Safe Haven Yoga',
            'slug' => 'safe-haven-yoga-bengaluru',
            'theme' => 'minimal',
            'status' => 'draft',
        ]);

        $section = WebsiteSection::create([
            'website_id' => $website->id,
            'section_type' => 'hero',
            'section_title' => 'Original Hero',
            'content_json' => ['heading' => 'Original Safe Heading'],
            'position' => 0,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => 'Rate limited'], 429)
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'not valid json {']]]]]], 200),
        ]);

        // 429 failure
        $this->actingAs($user)->postJson('/api/sections/' . $section->id . '/regenerate')
            ->assertStatus(424);

        // Invalid JSON failure
        $this->actingAs($user)->postJson('/api/sections/' . $section->id . '/regenerate')
            ->assertStatus(424);

        $this->assertDatabaseHas('website_sections', [
            'id' => $section->id,
            'section_title' => 'Original Hero',
        ]);
        $this->assertSame('Original Safe Heading', $section->fresh()->content_json['heading']);
    }

    public function test_deprecated_gemini_model_404_falls_back_to_gemini_3_5_flash_lite(): void
    {
        config(['services.gemini.model' => 'gemini-2.5-flash']);
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Fallback Cafe',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
        ]);

        $payload = [
            'website_name' => 'Fallback Cafe',
            'sections' => [
                [
                    'section_type' => 'hero',
                    'section_title' => 'Hero',
                    'content_json' => ['heading' => 'Fallback Cafe'],
                ],
            ],
        ];

        Http::fake([
            '*/models/gemini-2.5-flash:generateContent' => Http::response(['error' => ['message' => 'Model deprecated']], 404),
            '*/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]],
            ], 200),
        ]);

        $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate')
            ->assertCreated()
            ->assertJsonPath('website.website_name', 'Fallback Cafe');
    }

    public function test_gemini_503_high_demand_retries_and_recovers(): void
    {
        config(['services.gemini.model' => 'gemini-3.5-flash-lite']);
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Resilient Bistro',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
        ]);

        $payload = [
            'website_name' => 'Resilient Bistro',
            'sections' => [
                [
                    'section_type' => 'hero',
                    'section_title' => 'Hero',
                    'content_json' => ['heading' => 'Resilient Bistro'],
                ],
            ],
        ];

        Http::fake([
            '*/models/gemini-3.5-flash-lite:generateContent' => Http::sequence()
                ->push(['error' => ['message' => 'High demand']], 503)
                ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]]], 200),
        ]);

        $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate')
            ->assertCreated()
            ->assertJsonPath('website.website_name', 'Resilient Bistro');
    }

    public function test_gemini_503_discovers_active_fallback_model_from_models_api(): void
    {
        config(['services.gemini.model' => 'gemini-3.5-flash-lite']);
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Discovery Cafe',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
        ]);

        $payload = [
            'website_name' => 'Discovery Cafe',
            'sections' => [
                [
                    'section_type' => 'hero',
                    'section_title' => 'Hero',
                    'content_json' => ['heading' => 'Discovery Cafe'],
                ],
            ],
        ];

        Http::fake([
            '*/models/gemini-3.5-flash-lite:generateContent' => Http::response(['error' => ['message' => 'High demand']], 503),
            '*/v1beta/models' => Http::response([
                'models' => [
                    [
                        'name' => 'models/gemini-3-flash',
                        'supportedGenerationMethods' => ['generateContent'],
                    ],
                ],
            ], 200),
            '*/models/gemini-3-flash:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]],
            ], 200),
        ]);

        $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate')
            ->assertCreated()
            ->assertJsonPath('website.website_name', 'Discovery Cafe');
    }

    public function test_gemini_429_automatically_falls_back_to_mistral_when_configured(): void
    {
        config([
            'services.ai_provider' => 'auto',
            'services.gemini.api_key' => 'test-gemini-key',
            'services.mistral.api_key' => 'test-mistral-key',
            'services.mistral.model' => 'mistral-small-latest',
        ]);

        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Mistral Fallback Studio',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Consulting',
        ]);

        $payload = [
            'website_name' => 'Mistral Fallback Studio',
            'sections' => [
                [
                    'section_type' => 'hero',
                    'section_title' => 'Hero',
                    'content_json' => ['heading' => 'Mistral Fallback Studio'],
                ],
            ],
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'api.mistral.ai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode($payload)]]],
            ], 200),
        ]);

        $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate')
            ->assertCreated()
            ->assertJsonPath('website.website_name', 'Mistral Fallback Studio');
    }

    public function test_mistral_can_be_used_as_primary_provider(): void
    {
        config([
            'services.ai_provider' => 'mistral',
            'services.mistral.api_key' => 'test-mistral-key',
            'services.mistral.model' => 'mistral-small-latest',
        ]);

        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Mistral Direct Cafe',
            'city' => 'Pune',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
        ]);

        $payload = [
            'website_name' => 'Mistral Direct Cafe',
            'sections' => [
                [
                    'section_type' => 'hero',
                    'section_title' => 'Hero',
                    'content_json' => ['heading' => 'Mistral Direct Cafe'],
                ],
            ],
        ];

        Http::fake([
            'api.mistral.ai/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode($payload)]]],
            ], 200),
        ]);

        $this->actingAs($user)->postJson('/api/businesses/' . $business->id . '/generate')
            ->assertCreated()
            ->assertJsonPath('website.website_name', 'Mistral Direct Cafe');
    }
}
