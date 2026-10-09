<?php

namespace App\Http\Controllers;

use App\Http\Resources\TagihanResource;
use App\Models\Tagihan;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class TagihanController extends Controller
{
    public function store(Request $request, TenantContext $tenant): JsonResponse
    {
        $institusiId = $tenant->id();

        $data = $request->validate([
            'nomor_tagihan' => ['required', 'string', 'max:64',
                Rule::unique('tagihan')->where('institusi_id', $institusiId)],
            'nim' => ['required', 'string', 'max:32'],
            'semester' => ['required', 'string', 'max:16', 'regex:/^\d{4}\/[12]$/',
                Rule::unique('tagihan')->where('institusi_id', $institusiId)
                    ->where('nim', $request->input('nim'))],
            'nominal' => ['required', 'integer', 'min:1'],
            'kedaluwarsa_at' => ['required', 'date', 'after:now'],
        ]);

        $tagihan = Tagihan::create($data);

        return (new TagihanResource($tagihan->load('transaksi')))
            ->response()->setStatusCode(201);
    }

    public function show(string $nomorTagihan): TagihanResource
    {
        $tagihan = Tagihan::with('transaksi')
            ->where('nomor_tagihan', $nomorTagihan)
            ->firstOrFail();

        return new TagihanResource($tagihan);
    }

    public function indexMahasiswa(string $nim): AnonymousResourceCollection
    {
        $tagihan = Tagihan::with('transaksi')
            ->where('nim', $nim)
            ->orderByDesc('semester')
            ->get();

        return TagihanResource::collection($tagihan);
    }
}
