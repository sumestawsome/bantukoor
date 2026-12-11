<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\DesignReference;
use App\Models\Division;
use App\Models\Ormawa;
use App\Models\User;
use App\Services\FirestoreService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiParseAndArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $campus = Campus::create([
            'name' => 'Universitas Pendidikan Ganesha',
            'code' => 'UNDIKSHA',
            'slug' => 'undiksha',
            'city' => 'Singaraja',
        ]);

        $ormawa = Ormawa::create([
            'campus_id' => $campus->id,
            'name' => 'FORKOM KIP',
            'short_name' => 'FORKOM',
            'slug' => 'forkom-kip',
            'type' => 'UKM',
        ]);

        $this->division = Division::create([
            'ormawa_id' => $ormawa->id,
            'name' => 'Humas & Media Kreatif',
            'slug' => 'humas_media_kreatif',
            'is_active' => true,
            'is_core' => true,
        ]);

        $this->adminUser = User::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division->id,
            'email' => 'adminemail@gmail.com',
            'name' => 'Admin Tester',
            'password' => Hash::make('test-pass-only'),
            'global_role' => 'super_admin',
            'is_active' => true,
        ]);

        User::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division->id,
            'email' => 'dharma@bantukoor.test',
            'name' => 'Dharma Tanaya',
            'nickname' => 'Dharma',
            'password' => Hash::make('test-pass-only'),
            'global_role' => 'anggota',
            'is_active' => true,
        ]);

        DesignReference::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division->id,
            'created_by' => $this->adminUser->id,
            'title' => 'Piagam Narasumber Tahun Lalu',
            'event_name' => 'FGTS 2025',
            'category' => 'Desain & Visual',
            'subcategory' => 'Piagam / Sertifikat',
            'tags' => ['piagam', 'sertifikat', 'narasumber'],
        ]);
    }

    public function test_ai_parse_endpoint_with_transcript(): void
    {
        // Isolasi agar tidak memanggil API LLM live saat test deterministik parser
        config()->set('services.deepseek.key', '');
        config()->set('services.groq.key', '');
        config()->set('services.gemini.key', '');
        Http::fake(['*' => Http::response([], 503)]);

        $transcript = 'tambahkan tugas untuk Dharma Tanaya ya jobdesnya itu adalah membuat piagam narasumber forkom goes to school tongkatnya dua minggu lagi gripnya nanti menyusul atau redaksinya nanti menyusul untuk referensi desain carikan referensi acara-acara yang tahun lalu atau tahun-tahun sebelumnya yang berkaitan dengan sertifikat atau piagam';

        $response = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/tasks/ai-parse', [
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
        // Isolasi agar test tidak terpengaruh file firebase-credentials.json atau .env lokal
        $this->mock(FirestoreService::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(false);
        });

        $command = $this->artisan('firebase:extract-references')
            ->expectsOutputToContain('Kredensial Firebase Firestore BELUM terkonfigurasi');

        if (\Illuminate\Support\Facades\File::exists(storage_path('app/firestore_references_dump.json'))) {
            $command->expectsConfirmation(
                'Apakah Anda ingin mengimpor dari dump lokal tersebut ke MySQL dengan 5 perbaikan data?',
                'no'
            );
        }

        $command->assertExitCode(1);
    }

    public function test_firestore_service_credential_checker(): void
    {
        $service = app(FirestoreService::class);
        $this->assertIsBool($service->isConfigured());
    }
}
