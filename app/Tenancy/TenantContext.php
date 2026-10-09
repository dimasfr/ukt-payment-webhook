<?php

namespace App\Tenancy;

use LogicException;

/**
 * Menyimpan institusi aktif untuk request/proses saat ini.
 * Diisi oleh middleware API key (atau webhook setelah signature valid).
 */
class TenantContext
{
    private ?int $institusiId = null;

    public function set(int $institusiId): void
    {
        $this->institusiId = $institusiId;
    }

    public function clear(): void
    {
        $this->institusiId = null;
    }

    public function has(): bool
    {
        return $this->institusiId !== null;
    }

    public function id(): int
    {
        return $this->institusiId
            ?? throw new LogicException('Tenant context belum diset: query data tenant ditolak.');
    }
}
