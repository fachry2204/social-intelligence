<?php

namespace App\Exceptions;

class PlatformApiException extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $httpStatus = null, public readonly ?int $providerCode = null, public readonly ?int $providerSubcode = null)
    {
        parent::__construct('Permintaan API resmi gagal: '.$reason.'. Periksa izin atau hubungkan ulang akun.');
    }
}
