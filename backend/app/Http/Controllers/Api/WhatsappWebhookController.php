<?php

namespace App\Http\Controllers\Api;

use App\Services\WhatsappBotService;
use App\Services\WhatsappGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsappWebhookController extends BaseController
{
    public function __construct(
        protected WhatsappBotService $botService,
        protected WhatsappGatewayService $gatewayService
    ) {}

    /**
     * Endpoint webhook publik untuk Green-API (2-Way WhatsApp Bot).
     */
    public function handleGreenApi(Request $request): JsonResponse
    {
        $config = $this->gatewayService->getConfig();
        $expectedSecret = trim((string) ($config['webhook_secret'] ?? ''));

        // Keamanan ketat: tolak webhook apabila secret belum dikonfigurasi pada server
        if ($expectedSecret === '') {
            return response()->json([
                'success' => false,
                'message' => 'Service Unavailable: Webhook secret belum dikonfigurasi.',
            ], 503);
        }

        $providedSecret = $this->extractProvidedSecret($request);
        if ($providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Webhook secret tidak valid.',
            ], 401);
        }

        $payload = $request->all();
        if (! is_array($payload) || empty($payload['typeWebhook'])) {
            return response()->json([
                'success' => false,
                'message' => 'Bad Request: Payload webhook Green-API tidak valid.',
            ], 422);
        }

        $result = $this->botService->handleGreenApiWebhook($payload);

        return response()->json([
            'success' => true,
            'data' => $result,
        ], 200);
    }

    private function extractProvidedSecret(Request $request): string
    {
        $querySecret = trim((string) ($request->query('secret') ?? $request->query('token') ?? ''));
        if ($querySecret !== '') {
            return $querySecret;
        }

        $headerSecret = trim((string) ($request->header('X-Webhook-Secret') ?? ''));
        if ($headerSecret !== '') {
            return $headerSecret;
        }

        $authHeader = trim((string) ($request->header('Authorization') ?? ''));
        if (stripos($authHeader, 'Bearer ') === 0) {
            return trim(substr($authHeader, 7));
        }

        return $authHeader;
    }
}
