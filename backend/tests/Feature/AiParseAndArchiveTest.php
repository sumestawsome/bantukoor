<?php

namespace Tests\Feature;

use App\Models\DesignReference;
use App\Models\Division;
use App\Models\Ormawa;
use App\Models\User;
use App\Services\FirestoreService;
use Carbon\Carbon;
use Tests\TestCase;

class AiParseAndArchiveTest extends TestCase
{
    public function test_ai_parse_endpoint_with_transcript(): void
    {
        $user = User::where('email', 'adminemail@gmail.com')->first();
        if (! $user) {
            $user = User::factory()->create([
                'email' => 'test_admin@bantukoor.test',
                'name' => 'Admin Tester',
                'is_active' => true,
            ]);
        }

        $transcript = 'tambahkan tugas untuk Dharma Tanaya ya jobdesnya itu adalah membuat piagam narasumber forkom goes to school tongkatnya dua minggu lagi gripnya nanti menyusul atau redaksinya nanti menyusul untuk referensi desain carikan referensi acara-acara yang tahun lalu atau tahun-tahun sebelumnya yang berkaitan dengan sertifikat atau piagam';

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/tasks/ai-parse', [
            'transcript' => $transcript,
            'target_type' => 'divisi',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $tasks = $response->json('data.tasks');
        $this->assertIsArray($tasks);
        $this->assertCount(1, $tasks);

        $firstTask = $tasks[0];
        $this->assertSame('Membuat piagam narasumber', $firstTask['name']);
        $this->assertSame('', $firstTask['description']);
        $this->assertNull($firstTask['copywriting']);
        $this->assertNotNull($firstTask['deadline']);

        // Tenggat waktu harus +14 hari
        $expectedDate = Carbon::now('Asia/Makassar')->addWeeks(2)->format('Y-m-d');
        $this->assertStringContainsString($expectedDate, $firstTask['deadline']);

        // Rekomendasi arsip harus mencocokkan piagam / sertifikat
        $this->assertNotNull($firstTask['recommended_reference']);
        $this->assertStringContainsString('Piagam', $firstTask['recommended_reference']['title']);
    }

    public function test_firebase_command_shows_guidance_when_credentials_not_set(): void
    {
        $this->artisan('firebase:extract-references')
            ->expectsOutputToContain('Kredensial Firebase Firestore BELUM terkonfigurasi')
            ->assertExitCode(1);
    }

    public function test_firestore_service_credential_checker(): void
    {
        $service = app(FirestoreService::class);
        $this->assertIsBool($service->isConfigured());
    }
}

