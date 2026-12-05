<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\MechanicPhoneOtpService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

trait WithMechanicKycPayload
{
    protected function fakePng(
        string $name,
        int $width = 600,
        int $height = 400,
        ?string $seed = null
    ): UploadedFile {
        $chunk = static fn (string $type, string $data): string =>
            pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        $ihdr = pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0);
        $text = "Comment\0" . ($seed ?? ($name . ':' . bin2hex(random_bytes(8))));
        $idat = gzcompress(str_repeat("\x00", ($width + 1) * $height));

        $png = "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', $ihdr)
            . $chunk('tEXt', $text)
            . $chunk('IDAT', $idat)
            . $chunk('IEND', '');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    protected function mechanicKycFields(User $user, string $contactNumber = '09171234567'): array
    {
        Storage::fake('public');
        Storage::fake('private');

        $otpService = app(MechanicPhoneOtpService::class);
        $sent = $otpService->send($user->id, $contactNumber);
        $verified = $otpService->verify($user->id, $contactNumber, $sent['otp']);

        return [
            'name' => $user->name ?? 'Juan Dela Cruz',
            'latitude' => 8.4542,
            'longitude' => 124.6319,
            'contact_number' => $contactNumber,
            'phone_verification_token' => $verified['phone_verification_token'],
            'gov_id_type' => 'drivers_license',
            'gov_id_front' => $this->fakePng('id_front.png'),
            'gov_id_back' => $this->fakePng('id_back.png'),
            'selfie_with_id' => $this->fakePng('selfie.png'),
        ];
    }
}