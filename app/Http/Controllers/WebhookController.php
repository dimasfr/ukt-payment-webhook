<?php

namespace App\Http\Controllers;

use App\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __invoke(Request $request, WebhookService $service): JsonResponse
    {
        // Raw body wajib dipakai untuk verifikasi signature, bukan hasil parse ulang.
        $result = $service->handle(
            $request->getContent(),
            $request->header('X-Signature'),
            $request->ip(),
        );

        return response()->json($result->toResponseBody(), $result->httpStatus);
    }
}
