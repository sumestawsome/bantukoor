<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FirestoreService
{
    private ?string $projectId = null;
    private ?string $clientEmail = null;
    private ?string $privateKey = null;
    private ?string $credentialsSource = null;

    public function __construct()
    {
        $this->resolveCredentials();
    }

    /**
     * Resolusi kredensial Firebase dari file JSON atau variabel lingkungan (.env).
     */
    private function resolveCredentials(): void
    {
        $jsonPath = config('services.firebase.credentials_path');
        if ($jsonPath) {
            $candidatePaths = [
                $jsonPath,
                base_path($jsonPath),
                storage_path('app/firebase-credentials.json'),
            ];

            foreach ($candidatePaths as $path) {
                if (file_exists($path) && is_readable($path)) {
                    $content = @file_get_contents($path);
                    $decoded = json_decode((string) $content, true);

                    if (is_array($decoded) && ! empty($decoded['client_email']) && ! empty($decoded['private_key'])) {
                        $this->projectId = $decoded['project_id'] ?? null;
                        $this->clientEmail = $decoded['client_email'];
                        $this->privateKey = $decoded['private_key'];
                        $this->credentialsSource = "file ({$path})";

                        return;
                    }
                }
            }
        }

        $envProjectId = config('services.firebase.project_id') ?: env('FIREBASE_PROJECT_ID');
        $envClientEmail = config('services.firebase.client_email') ?: env('FIREBASE_CLIENT_EMAIL');
        $envPrivateKey = config('services.firebase.private_key') ?: env('FIREBASE_PRIVATE_KEY');

        if (! empty($envClientEmail) && ! empty($envPrivateKey)) {
            $this->projectId = $envProjectId;
            $this->clientEmail = $envClientEmail;
            $this->privateKey = $envPrivateKey;
            $this->credentialsSource = 'environment (.env)';
        }
    }

    /**
     * Cek apakah kredensial Firebase Firestore telah terkonfigurasi lengkap.
     */
    public function isConfigured(): bool
    {
        return ! empty($this->clientEmail) && ! empty($this->privateKey) && ! empty($this->projectId);
    }

    /**
     * Ambil sumber kredensial yang sedang aktif.
     */
    public function getCredentialsSource(): ?string
    {
        return $this->credentialsSource;
    }

    /**
     * Ambil project ID yang aktif.
     */
    public function getProjectId(): ?string
    {
        return $this->projectId;
    }

    /**
     * Base64Url encoder untuk JWT.
     */
    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Hasilkan Google OAuth2 Access Token menggunakan penandatanganan JWT Service Account (RS256).
     * Tidak membutuhkan ekstensi gRPC, murni PHP OpenSSL native & HTTP client.
     */
    public function getAccessToken(): ?string
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $cacheKey = 'firebase_firestore_access_token_'.md5($this->clientEmail.$this->projectId);
        $cachedToken = Cache::get($cacheKey);
        if ($cachedToken) {
            return $cachedToken;
        }

        $now = time();
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
        ];

        $payload = [
            'iss' => $this->clientEmail,
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud' => 'https://oauth2.googleapis.com/token',
            'exp' => $now + 3600,
            'iat' => $now,
        ];

        $encodedHeader = $this->base64UrlEncode(json_encode($header));
        $encodedPayload = $this->base64UrlEncode(json_encode($payload));
        $unsignedJwt = "{$encodedHeader}.{$encodedPayload}";

        $formattedPrivateKey = str_replace('\n', "\n", (string) $this->privateKey);
        $privateKeyResource = openssl_pkey_get_private($formattedPrivateKey);

        if (! $privateKeyResource) {
            Log::error('Firebase Service Account private key format is invalid for OpenSSL.');

            return null;
        }

        $signature = '';
        $success = openssl_sign($unsignedJwt, $signature, $privateKeyResource, OPENSSL_ALGO_SHA256);

        if (! $success) {
            Log::error('Failed to sign Google OAuth2 Service Account JWT.');

            return null;
        }

        $jwt = "{$unsignedJwt}.".$this->base64UrlEncode($signature);

        try {
            $response = Http::asForm()
                ->timeout(15)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $response->successful()) {
                Log::error('Firebase OAuth2 token request failed: '.$response->body());

                return null;
            }

            $tokenData = $response->json();
            $accessToken = $tokenData['access_token'] ?? null;
            $expiresIn = (int) ($tokenData['expires_in'] ?? 3600);

            if ($accessToken) {
                Cache::put($cacheKey, $accessToken, max(60, $expiresIn - 120));
            }

            return $accessToken;
        } catch (\Throwable $e) {
            Log::error('Exception during Firebase OAuth2 token exchange: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Konversi nilai tipe Firestore REST menjadi nilai PHP native secara rekursif.
     */
    public function parseFirestoreValue(mixed $valueObj): mixed
    {
        if (! is_array($valueObj)) {
            return $valueObj;
        }

        if (array_key_exists('stringValue', $valueObj)) {
            return (string) $valueObj['stringValue'];
        }
        if (array_key_exists('integerValue', $valueObj)) {
            return (int) $valueObj['integerValue'];
        }
        if (array_key_exists('doubleValue', $valueObj)) {
            return (float) $valueObj['doubleValue'];
        }
        if (array_key_exists('booleanValue', $valueObj)) {
            return (bool) $valueObj['booleanValue'];
        }
        if (array_key_exists('timestampValue', $valueObj)) {
            return (string) $valueObj['timestampValue'];
        }
        if (array_key_exists('nullValue', $valueObj)) {
            return null;
        }
        if (array_key_exists('arrayValue', $valueObj)) {
            $items = $valueObj['arrayValue']['values'] ?? [];

            return array_map([$this, 'parseFirestoreValue'], $items);
        }
        if (array_key_exists('mapValue', $valueObj)) {
            $fields = $valueObj['mapValue']['fields'] ?? [];
            $result = [];
            foreach ($fields as $key => $subValue) {
                $result[$key] = $this->parseFirestoreValue($subValue);
            }

            return $result;
        }
        if (array_key_exists('referenceValue', $valueObj)) {
            return (string) $valueObj['referenceValue'];
        }
        if (array_key_exists('geoPointValue', $valueObj)) {
            return $valueObj['geoPointValue'];
        }

        return $valueObj;
    }

    /**
     * Parse dokumen Firestore REST lengkap menjadi array asosiatif rapi.
     */
    public function parseDocument(array $rawDoc): array
    {
        $fullName = $rawDoc['name'] ?? '';
        $docId = basename($fullName);

        $parsedFields = [];
        foreach ($rawDoc['fields'] ?? [] as $key => $val) {
            $parsedFields[$key] = $this->parseFirestoreValue($val);
        }

        return array_merge($parsedFields, [
            '_firestore_id' => $docId,
            '_firestore_path' => $fullName,
            '_create_time' => $rawDoc['createTime'] ?? null,
            '_update_time' => $rawDoc['updateTime'] ?? null,
        ]);
    }

    /**
     * Ambil satu halaman dokumen dari koleksi Firestore menggunakan REST API.
     */
    public function listDocuments(
        string $collection,
        int $pageSize = 100,
        ?string $pageToken = null
    ): array {
        $token = $this->getAccessToken();
        if (! $token) {
            throw new \RuntimeException('Gagal mendapatkan Google OAuth2 access token.');
        }

        $url = "https://firestore.googleapis.com/v1/projects/{$this->projectId}/databases/(default)/documents/{$collection}";
        $params = ['pageSize' => $pageSize];
        if ($pageToken) {
            $params['pageToken'] = $pageToken;
        }

        $response = Http::withToken($token)
            ->timeout(20)
            ->get($url, $params);

        if (! $response->successful()) {
            throw new \RuntimeException('Firestore REST API error: '.$response->status().' - '.$response->body());
        }

        $json = $response->json();

        return [
            'documents' => $json['documents'] ?? [],
            'nextPageToken' => $json['nextPageToken'] ?? null,
        ];
    }

    /**
     * Ambil SELURUH dokumen dari koleksi Firestore dengan pagination otomatis (misal ~70+ dokumen).
     */
    public function getAllDocuments(string $collection, int $pageSize = 100): array
    {
        $allDocs = [];
        $pageToken = null;

        do {
            $result = $this->listDocuments($collection, $pageSize, $pageToken);
            $documents = $result['documents'];
            $allDocs = array_merge($allDocs, $documents);
            $pageToken = $result['nextPageToken'] ?? null;
        } while (! empty($pageToken));

        return $allDocs;
    }

    /**
     * Ambil subcollection dokumen jika ada (misal dokumen/files).
     */
    public function listSubcollectionDocuments(string $parentDocPath, string $subcollection): array
    {
        $token = $this->getAccessToken();
        if (! $token) {
            return [];
        }

        $url = "https://firestore.googleapis.com/v1/{$parentDocPath}/{$subcollection}";
        try {
            $response = Http::withToken($token)
                ->timeout(15)
                ->get($url);

            if (! $response->successful()) {
                return [];
            }

            return $response->json()['documents'] ?? [];
        } catch (\Throwable) {
            return [];
        }
    }
}

