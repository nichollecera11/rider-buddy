<?php

namespace App\Services\LtoOcr;

use Illuminate\Http\UploadedFile;

interface LtoDocumentParserInterface
{
    /**
     * Extract structured Philippine LTO CR or OR fields from an uploaded image in memory.
     *
     * @param  'cr'|'or'  $documentType
     */
    public function parse(UploadedFile $file, string $documentType): LtoScanResult;
}