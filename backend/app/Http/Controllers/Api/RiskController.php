<?php

namespace App\Http\Controllers\Api;

use App\Services\RiskEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RiskController extends BaseController
{
    public function __construct(
        protected RiskEngineService $riskEngine
    ) {}

    /**
     * Ringkasan skor risiko multi-faktor deterministik untuk Dashboard.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'event_id' => 'nullable|integer|exists:events,id',
            'division_id' => 'nullable|integer|exists:divisions,id',
            'pic_id' => 'nullable|integer|exists:users,id',
            'status' => 'nullable|string|max:50',
            'priority' => 'nullable|in:rendah,sedang,tinggi,kritis',
        ]);

        $summary = $this->riskEngine->analyzeForUser($request->user(), $filters);

        return $this->success($summary, 'Analisis risiko multi-faktor berhasil dihitung');
    }
}
