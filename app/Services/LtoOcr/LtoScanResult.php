<?php

namespace App\Services\LtoOcr;

class LtoScanResult
{
    public function __construct(
        public readonly bool $isValidDocument,
        public readonly bool $isBlurryOrUnreadable,
        public readonly string $expectedDocumentType,
        public readonly string $detectedDocumentType,
        public readonly ?string $rejectionReason,
        public readonly array $fields,
        public readonly array $confidence,
        public readonly array $warnings = [],
        public readonly string $provider = 'gemini',
    ) {}

    public function isRejected(): bool
    {
        return ! $this->isValidDocument || $this->isBlurryOrUnreadable;
    }

    public function rejectionCode(): ?string
    {
        if (! $this->isRejected()) {
            return null;
        }

        if ($this->isBlurryOrUnreadable) {
            return 'DOCUMENT_BLURRY';
        }

        if (
            in_array($this->detectedDocumentType, ['cr', 'or'], true)
            && $this->detectedDocumentType !== $this->expectedDocumentType
        ) {
            return 'WRONG_DOCUMENT_SLOT';
        }

        return 'INVALID_DOCUMENT';
    }

    public function toArray(): array
    {
        return [
            'accepted' => ! $this->isRejected(),
            'is_valid_document' => $this->isValidDocument,
            'is_blurry_or_unreadable' => $this->isBlurryOrUnreadable,
            'expected_document_type' => $this->expectedDocumentType,
            'detected_document_type' => $this->detectedDocumentType,
            'rejection_code' => $this->rejectionCode(),
            'rejection_reason' => $this->rejectionReason,
            'fields' => $this->fields,
            'confidence' => $this->confidence,
            'warnings' => $this->warnings,
            'provider' => $this->provider,
        ];
    }
}