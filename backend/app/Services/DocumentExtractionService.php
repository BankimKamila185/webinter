<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ExtractedFact;
use App\Models\Source;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Throwable;

class DocumentExtractionService
{
    public const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB

    /**
     * Allow-listed extensions mapped to allowed MIME types.
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    public function __construct(
        private readonly ?Parser $pdfParser = null,
    ) {}

    public function storeAndProcessUpload(Business $business, UploadedFile $file): Source
    {
        // TODO(security): Integrate antivirus/malware scanning and CDR sanitization before permanent storage in production.
        $extension = strtolower($file->getClientOriginalExtension());
        if (! array_key_exists($extension, self::ALLOWED_TYPES)) {
            throw new \InvalidArgumentException('Unsupported file extension.');
        }

        if ($file->getSize() === false || $file->getSize() > self::MAX_FILE_SIZE_BYTES) {
            throw new \InvalidArgumentException('File exceeds the 10 MB limit.');
        }

        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw new \InvalidArgumentException('Uploaded file could not be read.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($realPath);
        if (! in_array($detectedMime, self::ALLOWED_TYPES[$extension], true)) {
            throw new \InvalidArgumentException('File content does not match its declared type.');
        }

        if (! $this->matchesMagicBytes($realPath, $extension)) {
            throw new \InvalidArgumentException('File signature validation failed.');
        }

        $safeOriginalName = basename($file->getClientOriginalName());
        $safeOriginalName = preg_replace('/[^A-Za-z0-9._-]/', '_', $safeOriginalName) ?: ('upload.' . $extension);
        $uuidFilename = Str::uuid()->toString() . '.' . $extension;
        $directory = 'business_uploads/' . (int) $business->id;

        $storedPath = Storage::disk('local')->putFileAs($directory, $file, $uuidFilename);
        if ($storedPath === false) {
            throw new \RuntimeException('Failed to store uploaded file.');
        }

        $isPdf = $extension === 'pdf';
        $sourceType = $isPdf ? 'pdf' : 'image';
        $extractedText = null;
        $status = 'processed';
        $statusMessage = $isPdf ? 'PDF uploaded.' : 'Business image uploaded and ready for gallery/sections.';

        if ($isPdf) {
            [$extractedText, $status, $statusMessage] = $this->extractPdfText(
                Storage::disk('local')->path($storedPath)
            );
        }

        $source = Source::create([
            'business_id' => $business->id,
            'source_type' => $sourceType,
            'source_url' => null,
            'file_path' => $storedPath,
            'original_filename' => Str::limit($safeOriginalName, 250, ''),
            'mime_type' => $detectedMime,
            'file_size' => $file->getSize() ?: null,
            'extracted_text' => $extractedText,
            'processing_status' => $status,
            'status_message' => $statusMessage,
        ]);

        if ($isPdf && is_string($extractedText) && trim($extractedText) !== '') {
            $this->extractFactsFromText($business, $source, $extractedText, 'pdf_parser');
        }

        return $source;
    }

    /**
     * Extract candidate structured facts from plain text (PDFs or web pages).
     *
     * @return list<ExtractedFact>
     */
    public function extractFactsFromText(
        Business $business,
        Source $source,
        string $text,
        string $method = 'text_parser',
        string $defaultStatus = ExtractedFact::STATUS_UNVERIFIED
    ): array {
        $created = [];
        $normalized = preg_replace("/\r\n?/", "\n", $text) ?? $text;

        // Extract phone numbers (Indian/international formats, 10-15 digits)
        if (preg_match_all('/(?:\+?\d{1,3}[\s.-]?)?(?:\(?\d{2,5}\)?[\s.-]?)?\d{3,5}[\s.-]?\d{4,6}/', $normalized, $phoneMatches)) {
            $seenPhones = [];
            foreach ($phoneMatches[0] as $rawPhone) {
                $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
                if (strlen($digits) >= 10 && strlen($digits) <= 13 && ! isset($seenPhones[$digits])) {
                    $seenPhones[$digits] = true;
                    $created[] = $this->recordFactIfNew(
                        $business,
                        $source,
                        'phone',
                        trim($rawPhone),
                        $method,
                        $defaultStatus,
                        0.82
                    );
                }
            }
        }

        // Extract emails
        if (preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $normalized, $emailMatches)) {
            $seenEmails = [];
            foreach ($emailMatches[0] as $email) {
                $lower = mb_strtolower(trim($email));
                if (! isset($seenEmails[$lower])) {
                    $seenEmails[$lower] = true;
                    $created[] = $this->recordFactIfNew(
                        $business,
                        $source,
                        'email',
                        $lower,
                        $method,
                        $defaultStatus,
                        0.88
                    );
                }
            }
        }

        // Extract opening hours lines
        if (preg_match_all('/(?:hours|open|timings|mon(?:day)?\s*[-–to]+\s*sun(?:day)?|daily)\s*:?\s*([^\n]{5,90})/i', $normalized, $hoursMatches)) {
            foreach (array_slice($hoursMatches[0], 0, 2) as $hoursLine) {
                $created[] = $this->recordFactIfNew(
                    $business,
                    $source,
                    'hours',
                    trim($hoursLine),
                    $method,
                    $defaultStatus,
                    0.75
                );
            }
        }

        // Extract address lines
        if (preg_match_all('/(?:address|located at|location)\s*:\s*([^\n]{10,160})/i', $normalized, $addrMatches)) {
            foreach (array_slice($addrMatches[1], 0, 2) as $addr) {
                $created[] = $this->recordFactIfNew(
                    $business,
                    $source,
                    'address',
                    trim($addr),
                    $method,
                    $defaultStatus,
                    0.78
                );
            }
        }

        // Extract price / menu / service items (lines containing currency symbol or Rs/INR/$ + number)
        $lines = array_filter(array_map('trim', explode("\n", $normalized)));
        $itemCount = 0;
        foreach ($lines as $line) {
            if ($itemCount >= 12) {
                break;
            }
            if (strlen($line) < 6 || strlen($line) > 140) {
                continue;
            }
            if (preg_match('/(?:₹|\$|€|£|\b(?:INR|Rs\.?))\s*\d+/i', $line)) {
                $created[] = $this->recordFactIfNew(
                    $business,
                    $source,
                    'offering_with_price',
                    $line,
                    $method,
                    $defaultStatus,
                    0.80
                );
                $itemCount++;
            }
        }

        return array_values(array_filter($created));
    }

    private function recordFactIfNew(
        Business $business,
        Source $source,
        string $key,
        string $value,
        string $method,
        string $status,
        float $confidence
    ): ?ExtractedFact {
        $cleanValue = Str::limit(trim($value), 500, '');
        if ($cleanValue === '') {
            return null;
        }

        $exists = ExtractedFact::query()
            ->where('business_id', $business->id)
            ->where('fact_key', $key)
            ->where('fact_value', $cleanValue)
            ->exists();

        if ($exists) {
            return null;
        }

        return ExtractedFact::create([
            'business_id' => $business->id,
            'source_id' => $source->id,
            'fact_key' => $key,
            'fact_value' => $cleanValue,
            'extraction_method' => $method,
            'verification_status' => $status,
            'confidence' => $confidence,
        ]);
    }

    /**
     * @return array{0: ?string, 1: string, 2: string}
     */
    private function extractPdfText(string $absolutePath): array
    {
        try {
            $parser = $this->pdfParser ?? new Parser();
            $pdf = $parser->parseFile($absolutePath);
            $text = trim($pdf->getText());

            if ($text === '') {
                return [
                    null,
                    'manual_input_required',
                    'PDF parsed, but no selectable text was found (it may be a scanned image PDF).',
                ];
            }

            return [
                Str::limit($text, 50000, ''),
                'processed',
                'PDF text extracted successfully.',
            ];
        } catch (Throwable $e) {
            Log::warning('PDF extraction failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                null,
                'failed',
                'Could not extract text from PDF. Please verify or enter details manually.',
            ];
        }
    }

    private function matchesMagicBytes(string $path, string $extension): bool
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $bytes = fread($handle, 16);
        fclose($handle);

        if ($bytes === false || strlen($bytes) < 4) {
            return false;
        }

        return match ($extension) {
            'pdf' => str_starts_with($bytes, '%PDF-'),
            'jpg', 'jpeg' => str_starts_with($bytes, "\xFF\xD8\xFF"),
            'png' => str_starts_with($bytes, "\x89PNG\r\n\x1A\n"),
            'webp' => strlen($bytes) >= 12
                && substr($bytes, 0, 4) === 'RIFF'
                && substr($bytes, 8, 4) === 'WEBP',
            default => false,
        };
    }
}
