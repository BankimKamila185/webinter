<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_create_business_and_initial_facts_are_recorded(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/businesses', [
            'business_name' => 'Royal Spice Bistro',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
            'phone' => '+91 98200 11223',
            'email' => 'hello@royalspice.in',
        ]);

        $response->assertCreated()
            ->assertJsonPath('business.business_name', 'Royal Spice Bistro');

        $this->assertDatabaseHas('businesses', [
            'user_id' => $user->id,
            'business_name' => 'Royal Spice Bistro',
        ]);
        $this->assertDatabaseHas('extracted_facts', [
            'fact_key' => 'phone',
            'fact_value' => '+91 98200 11223',
            'verification_status' => 'verified',
        ]);
    }

    public function test_user_can_upload_valid_pdf_and_extract_text_and_facts(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Brew & Crumb',
            'city' => 'Mumbai',
            'country' => 'India',
            'category' => 'Restaurant & Cafe',
        ]);

        $pdfBytes = $this->buildMinimalPdf("Brew and Crumb Menu\nCold Coffee Rs. 180\nPhone: +91 9876543210");
        $file = UploadedFile::fake()->createWithContent('menu.pdf', $pdfBytes);

        $response = $this->actingAs($user)->post('/api/businesses/' . $business->id . '/sources', [
            'files' => [$file],
        ], ['Accept' => 'application/json']);

        $response->assertCreated();

        $this->assertDatabaseHas('sources', [
            'business_id' => $business->id,
            'source_type' => 'pdf',
            'original_filename' => 'menu.pdf',
            'processing_status' => 'processed',
        ]);

        $this->assertDatabaseHas('extracted_facts', [
            'business_id' => $business->id,
            'fact_key' => 'offering_with_price',
            'fact_value' => 'Cold Coffee Rs. 180',
        ]);
    }

    public function test_upload_rejects_spoofed_magic_bytes(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'business_name' => 'Studio Nine',
            'city' => 'Pune',
            'country' => 'India',
            'category' => 'Design',
        ]);

        $fakePdf = UploadedFile::fake()->createWithContent('malicious.pdf', '<html><script>alert(1)</script></html>');

        $this->actingAs($user)->post('/api/businesses/' . $business->id . '/sources', [
            'files' => [$fakePdf],
        ], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_unauthorized_user_cannot_access_or_modify_other_users_business(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $business = Business::create([
            'user_id' => $owner->id,
            'business_name' => 'Owner Only Clinic',
            'city' => 'Delhi',
            'country' => 'India',
            'category' => 'Healthcare',
        ]);

        $this->actingAs($otherUser)->getJson('/api/businesses/' . $business->id)->assertForbidden();
        $this->actingAs($otherUser)->putJson('/api/businesses/' . $business->id, ['city' => 'Goa'])->assertForbidden();
        $this->actingAs($otherUser)->deleteJson('/api/businesses/' . $business->id)->assertForbidden();
        $this->actingAs($otherUser)->postJson('/api/businesses/' . $business->id . '/research')->assertForbidden();
    }

    private function buildMinimalPdf(string $text): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $lines = explode("\n", $escaped);
        $stream = "BT\n/F1 12 Tf\n50 750 Td\n";
        foreach ($lines as $idx => $line) {
            if ($idx > 0) {
                $stream .= "0 -18 Td\n";
            }
            $stream .= "({$line}) Tj\n";
        }
        $stream .= "ET";

        $objects = [
            "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n",
            "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n",
            "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj\n",
            "4 0 obj << /Length " . strlen($stream) . " >> stream\n{$stream}\nendstream endobj\n",
            "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }
}
