<?php

namespace App\Services\LtoOcr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiLtoDocumentParser implements LtoDocumentParserInterface
{
    public function parse(UploadedFile $file, string$documentType): LtoScanResult
    {
        $apiKey = trim((string) config('services.lto_ocr.gemini.api_key'));
        $primaryModel = trim((string) config('services.lto_ocr.gemini.model')) ?: 'gemini-2.5-flash';$fallbackModels = (array) config('services.lto_ocr.gemini.fallback_models', []);
        $models = array_values(array_unique(array_filter([$primaryModel, ...$fallbackModels])));$timeout = (int) config('services.lto_ocr.gemini.timeout', 45);

        if ($apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY is not configured.');
        }

        $mimeType =$file->getMimeType() ?: 'image/jpeg';
        $base64Image = base64_encode($file->get());

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $this->buildPrompt($documentType)],
                        [
                            'inlineData' => [
                                'mimeType' => $mimeType,
                                'data' => $base64Image,
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->responseSchema(),
            ],
        ];

        $response = null;

        foreach ($models as $index =>$model) {
            $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
            $hasNext = $index < count($models) - 1;

            try {
                $response = Http::timeout($timeout)
                    ->acceptJson()
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post($endpoint,$payload);
            } catch (ConnectionException $e) {
                Log::warning('Gemini LTO OCR Timeout', [
                    'model' => $model,
                    'error' => $e->getMessage(),
                ]);

                if ($hasNext) {
                    continue;
                }

                throw new RuntimeException('AI document scanner timed out. Please try again or enter details manually.');
            }

            if ($response->successful()) {
                break;
            }

            Log::error('Gemini LTO OCR HTTP Error', [
                'model' => $model,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            if ($hasNext && in_array($response->status(), [429, 500, 503, 504], true)) {
                continue;
            }

            throw new RuntimeException('AI document scanner is temporarily unavailable. Please try again or enter details manually.');
        }

        if ($response === null) {
            throw new RuntimeException('AI document scanner is temporarily unavailable. Please try again or enter details manually.');
        }

        $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text');$decoded = is_string($rawText) ? json_decode($rawText, true) : null;

        if (! is_array($decoded)) {
            Log::warning('Gemini LTO OCR Malformed JSON', ['raw' => $rawText]);
            throw new RuntimeException('Could not interpret the scan result. Please retake the photo or enter details manually.');
        }

        return $this->normalizeResult($decoded,$documentType);
    }

    private function buildPrompt(string $documentType): string
    {
        $expectedLabel =$documentType === 'cr'
            ? 'Philippine LTO Certificate of Registration (CR)'
            : 'Philippine LTO Official Receipt (OR)';

        return <<<PROMPT
You are a strict Philippine Land Transportation Office (LTO) document quality inspector and OCR extractor for motorcycles.

The rider uploaded this image into the "{$documentType}" slot, expecting a {$expectedLabel}.

Step 1 — Document Quality & Authenticity Check:
- Determine if the image is a genuine Philippine LTO CR ("cr"), Philippine LTO OR ("or"), or neither ("unknown").
- Set is_blurry_or_unreadable = true if the image is out of focus, motion-blurred, overly dark, washed out by glare, heavily cropped, or too low-resolution to reliably read the primary ID/number fields.
- Set is_valid_document = true ONLY if detected_document_type matches "{$documentType}" AND the document is readable enough to extract key fields.
- If is_blurry_or_unreadable is true OR is_valid_document is false, write a short, helpful rider-facing rejection_reason explaining what is wrong and how to fix it (e.g., "Photo is too blurry to read the engine and chassis numbers. Retake in brighter lighting on a flat surface." or "This looks like an Official Receipt (OR). Please upload your Certificate of Registration (CR) in this slot.").

Step 2 — Structured Field Extraction (return null for any field not present on this document):
- For CR: extract mv_file_number, cr_number, plate_number, engine_number, chassis_number, lto_field_office, AND vehicle details printed on the CR:
  - make (motorcycle brand from "MAKE", e.g., "HONDA", "YAMAHA", "SUZUKI", "KAWASAKI")
  - series (motorcycle model from "SERIES", e.g., "CLICK 125I", "NMAX", "RAIDER R150", "MIO SOUL I 125")
  - year_model (4-digit year from "YEAR MODEL", e.g., "2023")
  - color (from "COLOR", e.g., "BLACK", "MATTE BLACK", "PEARL WHITE")
  - engine_capacity (piston displacement in cc as digits only from "PISTON DISPLACEMENT", e.g., "125" or "155")
  - fuel_type (from "FUEL": return "gasoline" for GAS/GASOLINE/UNLEADED or "electric" for ELECTRIC/EV, otherwise null)
  - cr_date (date issued / date of registration printed on CR formatted as YYYY-MM-DD)
- For OR: extract or_number, or_date (YYYY-MM-DD), registration_expiry (YYYY-MM-DD if explicitly printed), plate_number (if printed), mv_file_number (if printed), and lto_field_office.
- Never guess or invent numbers or specs. Be careful with look-alike characters (0 vs O, 1 vs I, 8 vs B, 5 vs S).
- Rate each field's confidence as "high", "medium", or "low". Set "low" if a field is null, faded, or has ambiguous characters.
PROMPT;
    }

    private function responseSchema(): array
    {
        $nullableString = ['type' => 'STRING', 'nullable' => true];$confidenceEnum = ['type' => 'STRING', 'enum' => ['high', 'medium', 'low']];

        return [
            'type' => 'OBJECT',
            'properties' => [
                'is_valid_document' => ['type' => 'BOOLEAN'],
                'is_blurry_or_unreadable' => ['type' => 'BOOLEAN'],
                'detected_document_type' => ['type' => 'STRING', 'enum' => ['cr', 'or', 'unknown']],
                'rejection_reason' => $nullableString,
                'fields' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'mv_file_number' => $nullableString,
                        'cr_number' => $nullableString,
                        'plate_number' => $nullableString,
                        'engine_number' => $nullableString,
                        'chassis_number' => $nullableString,
                        'or_number' => $nullableString,
                        'or_date' => $nullableString,
                        'registration_expiry' => $nullableString,
                        'lto_field_office' => $nullableString,
                        'make' => $nullableString,
                        'series' => $nullableString,
                        'year_model' => $nullableString,
                        'color' => $nullableString,
                        'engine_capacity' => $nullableString,
                        'fuel_type' => $nullableString,
                        'cr_date' => $nullableString,
                    ],
                ],
                'confidence' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'mv_file_number' => $confidenceEnum,
                        'cr_number' => $confidenceEnum,
                        'plate_number' => $confidenceEnum,
                        'engine_number' => $confidenceEnum,
                        'chassis_number' => $confidenceEnum,
                        'or_number' => $confidenceEnum,
                        'or_date' => $confidenceEnum,
                        'registration_expiry' => $confidenceEnum,
                        'lto_field_office' => $confidenceEnum,
                        'make' => $confidenceEnum,
                        'series' => $confidenceEnum,
                        'year_model' => $confidenceEnum,
                        'color' => $confidenceEnum,
                        'engine_capacity' => $confidenceEnum,
                        'fuel_type' => $confidenceEnum,
                        'cr_date' => $confidenceEnum,
                    ],
                ],
                'warnings' => [
                    'type' => 'ARRAY',
                    'items' => ['type' => 'STRING'],
                ],
            ],
            'required' => [
                'is_valid_document',
                'is_blurry_or_unreadable',
                'detected_document_type',
                'fields',
                'confidence',
            ],
        ];
    }

    private function normalizeResult(array $raw, string$documentType): LtoScanResult
    {
        $detected = in_array($raw['detected_document_type'] ?? null, ['cr', 'or', 'unknown'], true)
            ? $raw['detected_document_type']
            : 'unknown';

        $isBlurry = (bool) ($raw['is_blurry_or_unreadable'] ?? false);
        $isValid = (bool) ($raw['is_valid_document'] ?? false) && ! $isBlurry && $detected ===$documentType;

        $rawFields = is_array($raw['fields'] ?? null) ? $raw['fields'] : [];
        $rawConfidence = is_array($raw['confidence'] ?? null) ? $raw['confidence'] : [];$warnings = array_values(array_filter(
            is_array($raw['warnings'] ?? null) ? $raw['warnings'] : [],
            fn ($item) => is_string($item) && trim($item) !== ''
        ));

        $cleanUpper = fn (?string $val) => $val !== null && trim($val) !== ''
            ? strtoupper(preg_replace('/\s+/', ' ', trim($val)))
            : null;

        $cleanText = fn (?string $val) => $val !== null && trim($val) !== ''
            ? preg_replace('/\s+/', ' ', trim($val))
            : null;

        $orDate = PhLtoScheduleHelper::safeParseDate($rawFields['or_date'] ?? null)?->toDateString();
        $regExpiry = PhLtoScheduleHelper::safeParseDate($rawFields['registration_expiry'] ?? null)?->toDateString();
        $crDate = PhLtoScheduleHelper::safeParseDate($rawFields['cr_date'] ?? null)?->toDateString();

        $yearModel = null;
        if (isset($rawFields['year_model']) && preg_match('/\b(19\d{2}|20\d{2})\b/', (string) $rawFields['year_model'],$m)) {
            $yearModel =$m[1];
        }

        $engineCapacity = null;
        if (isset($rawFields['engine_capacity']) && preg_match('/(\d+(?:\.\d+)?)/', (string) $rawFields['engine_capacity'],$m)) {
            $cc = (int) round((float)$m[1]);
            if ($cc > 0 &&$cc <= 3000) {
                $engineCapacity = (string)$cc;
            }
        }

        $fuelType = null;
        if (isset($rawFields['fuel_type']) && trim((string)$rawFields['fuel_type']) !== '') {
            $fuelRaw = strtolower(trim((string)$rawFields['fuel_type']));
            if (str_contains($fuelRaw, 'elec') || $fuelRaw === 'ev') {$fuelType = 'electric';
            } elseif (str_contains($fuelRaw, 'gas') || str_contains($fuelRaw, 'petrol') || str_contains($fuelRaw, 'unleaded')) {$fuelType = 'gasoline';
            }
        }

        $fields = [
            'mv_file_number' => $cleanUpper($rawFields['mv_file_number'] ?? null),
            'cr_number' => $cleanUpper($rawFields['cr_number'] ?? null),
            'plate_number' => $cleanUpper($rawFields['plate_number'] ?? null),
            'engine_number' => $cleanUpper($rawFields['engine_number'] ?? null),
            'chassis_number' => $cleanUpper($rawFields['chassis_number'] ?? null),
            'or_number' => $cleanUpper($rawFields['or_number'] ?? null),
            'or_date' => $orDate,
            'registration_expiry' => $regExpiry,
            'lto_field_office' => $cleanText($rawFields['lto_field_office'] ?? null),
            'make' => $cleanUpper($rawFields['make'] ?? null),
            'series' => $cleanUpper($rawFields['series'] ?? null),
            'year_model' => $yearModel,
            'color' => $cleanText($rawFields['color'] ?? null),
            'engine_capacity' => $engineCapacity,
            'fuel_type' => $fuelType,
            'cr_date' => $crDate,
        ];

        $confidence = [];
        foreach (array_keys($fields) as $key) {$level = $rawConfidence[$key] ?? 'low';
            $confidence[$key] = in_array($level, ['high', 'medium', 'low'], true) ?$level : 'low';
        }

        if ($isValid && $documentType === 'or' &&$fields['registration_expiry'] === null && $fields['plate_number']) {$estimated = PhLtoScheduleHelper::estimateExpiryFromPlate($fields['plate_number'],$fields['or_date']);
            if ($estimated) {
                $fields['registration_expiry'] =$estimated;
                $confidence['registration_expiry'] = 'medium';$warnings[] = 'Registration expiry was estimated from your plate number LTO renewal schedule. Please verify.';
            }
        }

        $rejectionReason = isset($raw['rejection_reason']) && trim((string)$raw['rejection_reason']) !== ''
            ? trim((string) $raw['rejection_reason'])
            : null;

        if (! $isValid &&$rejectionReason === null) {
            if ($isBlurry) {$rejectionReason = 'Photo is too blurry or unreadable. Please retake in bright, even lighting.';
            } elseif ($detected !==$documentType && $detected !== 'unknown') {$expectedName = strtoupper($documentType);$detectedName = strtoupper($detected);$rejectionReason = "This looks like an LTO {$detectedName}, not a {$expectedName}. Please upload the correct document.";
            } else {
                $rejectionReason = 'Could not verify this as a valid Philippine LTO document. Please retake a clear photo of the full page.';
            }
        }

        return new LtoScanResult(
            isValidDocument: $isValid,
            isBlurryOrUnreadable: $isBlurry,
            expectedDocumentType: $documentType,
            detectedDocumentType: $detected,
            rejectionReason: $isValid ? null : $rejectionReason,
            fields: $fields,
            confidence: $confidence,
            warnings: $warnings,
            provider: 'gemini',
        );
    }
}