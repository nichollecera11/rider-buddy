<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LtoDocumentScanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.lto_ocr.gemini.api_key', 'test-fake-key');
        config()->set('services.lto_ocr.gemini.model', 'gemini-3.8-flash');
    }

    public function test_it_extracts_cr_fields_from_clear_document(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'is_valid_document' => true,
                                'is_blurry_or_unreadable' => false,
                                'detected_document_type' => 'cr',
                                'rejection_reason' => null,
                                'fields' => [
                                    'mv_file_number' => '1001-00000123456',
                                    'cr_number' => 'CR-99887766',
                                    'plate_number' => '123abc',
                                    'engine_number' => 'k2fa1234567',
                                    'chassis_number' => 'mh1jf9110pk123456',
                                    'or_number' => null,
                                    'or_date' => null,
                                    'registration_expiry' => null,
                                    'lto_field_office' => 'Cagayan de Oro District Office',
                                ],
                                'confidence' => [
                                    'mv_file_number' => 'high',
                                    'cr_number' => 'high',
                                    'plate_number' => 'high',
                                    'engine_number' => 'medium',
                                    'chassis_number' => 'high',
                                    'or_number' => 'low',
                                    'or_date' => 'low',
                                    'registration_expiry' => 'low',
                                    'lto_field_office' => 'high',
                                ],
                                'warnings' => [],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->postJson('/api/lto-compliance/scan', [
            'document_type' => 'cr',
            'file' => $this->fakePng('cr.png')
        ]);

        $response->assertOk()
            ->assertJsonPath('data.accepted', true)
            ->assertJsonPath('data.fields.plate_number', '123ABC')
            ->assertJsonPath('data.fields.engine_number', 'K2FA1234567')
            ->assertJsonPath('data.confidence.engine_number', 'medium');
    }

    public function test_it_rejects_blurry_document_with_422(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'is_valid_document' => false,
                                'is_blurry_or_unreadable' => true,
                                'detected_document_type' => 'cr',
                                'rejection_reason' => 'Photo is too blurry to read the chassis and engine numbers. Please retake in better lighting.',
                                'fields' => [],
                                'confidence' => [],
                                'warnings' => [],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->postJson('/api/lto-compliance/scan', [
            'document_type' => 'cr',
            'file' => $this->fakePng('blurry.png')
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'DOCUMENT_BLURRY')
            ->assertJsonPath('data.is_blurry_or_unreadable', true);
    }

    public function test_it_estimates_or_expiry_from_plate_number_when_missing(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'is_valid_document' => true,
                                'is_blurry_or_unreadable' => false,
                                'detected_document_type' => 'or',
                                'rejection_reason' => null,
                                'fields' => [
                                    'mv_file_number' => null,
                                    'cr_number' => null,
                                    'plate_number' => 'AB12345',
                                    'engine_number' => null,
                                    'chassis_number' => null,
                                    'or_number' => 'OR-2026-554433',
                                    'or_date' => '2026-05-10',
                                    'registration_expiry' => null,
                                    'lto_field_office' => 'CDO District Office',
                                ],
                                'confidence' => [
                                    'mv_file_number' => 'low',
                                    'cr_number' => 'low',
                                    'plate_number' => 'high',
                                    'engine_number' => 'low',
                                    'chassis_number' => 'low',
                                    'or_number' => 'high',
                                    'or_date' => 'high',
                                    'registration_expiry' => 'low',
                                    'lto_field_office' => 'high',
                                ],
                                'warnings' => [],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->postJson('/api/lto-compliance/scan', [
            'document_type' => 'or',
            'file' => $this->fakePng('or.png')
        ]);

        $response->assertOk()
            ->assertJsonPath('data.fields.registration_expiry', '2027-05-14')
            ->assertJsonPath('data.confidence.registration_expiry', 'medium');
    }

    private function fakePng(string $name): UploadedFile
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent($name, $pngBytes);
    }
}