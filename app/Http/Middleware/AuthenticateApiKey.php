<?php

namespace App\Http\Middleware;

use App\Models\Institusi;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengautentikasi sistem kampus lewat API key. institusi_id diturunkan dari key,
 * tidak pernah dari input klien.
 */
class AuthenticateApiKey
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-Api-Key') ?? $request->bearerToken();

        $institusi = $apiKey
            ? Institusi::where('api_key_hash', Institusi::hashApiKey($apiKey))->first()
            : null;

        if (! $institusi) {
            return response()->json(['message' => 'API key tidak valid.'], 401);
        }

        $this->tenant->set($institusi->id);

        try {
            return $next($request);
        } finally {
            $this->tenant->clear();
        }
    }
}
