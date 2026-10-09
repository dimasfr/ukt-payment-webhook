<?php

namespace App\Services;

final class WebhookResult
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $hasil, // diproses | duplikat | diabaikan | anomali | ditolak
        public readonly ?string $keterangan = null,
    ) {}

    public function toResponseBody(): array
    {
        return array_filter(
            ['hasil' => $this->hasil, 'keterangan' => $this->keterangan],
            fn ($v) => $v !== null,
        );
    }
}
