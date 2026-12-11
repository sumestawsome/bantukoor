<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\Event;
use App\Models\EventMember;
use App\Models\Ormawa;
use App\Models\SystemSetting;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskStatusLog;
use App\Models\User;
use App\Services\AI\AiHealthCheckService;
use App\Services\AI\AiProviderManager;
use App\Services\AI\Contracts\AiProviderInterface;
use App\Services\GroqBotAssistantService;
use App\Services\ReportExportService;
use App\Services\RiskEngineService;
use App\Services\WhatsappBotService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class BantukoorPhaseNextTest extends TestCase
{
    private User $admin;

    private User $memberA;

    private User $memberB;

    private Division $division1;

    private Division $division2;

    private Event $event1;

    private Event $event2;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Pengujian terisolasi wajib menggunakan SQLite :memory:.');
        }

        $this->buildIsolatedSchema();
        Cache::flush();
        SystemSetting::clearCache();
        $this->seedIsolatedFixtures();
    }

    private function buildIsolatedSchema(): void
    {
        Schema::create('campuses', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('slug')->nullable();
            $t->string('city')->nullable();
            $t->timestamps();
        });

        Schema::create('ormawas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('campus_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->string('slug')->nullable();
            $t->string('type')->nullable();
            $t->string('whatsapp_group_id')->nullable();
            $t->string('logo_url')->nullable();
            $t->timestamps();
        });

        Schema::create('divisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ormawa_id')->nullable();
            $t->string('name');
            $t->string('slug')->nullable();
            $t->text('description')->nullable();
            $t->unsignedBigInteger('coordinator_id')->nullable();
            $t->string('whatsapp_group_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_core')->default(false);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ormawa_id')->nullable();
            $t->unsignedBigInteger('division_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('whatsapp_number')->nullable();
            $t->string('global_role')->default('anggota');
            $t->string('avatar_url')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('whatsapp_command_pin')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('division_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('division_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role_in_division')->default('anggota');
            $t->timestamps();
        });

        Schema::create('events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ormawa_id')->nullable();
            $t->unsignedBigInteger('division_id')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->date('event_date')->nullable();
            $t->unsignedBigInteger('coordinator_id')->nullable();
            $t->unsignedBigInteger('secretary_id')->nullable();
            $t->string('status')->default('persiapan');
            $t->integer('progress_percentage')->default(0);
            $t->string('whatsapp_group_id')->nullable();
            $t->string('whatsapp_group_name')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('event_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('event_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role_in_event')->default('anggota_sie');
            $t->string('sie_name')->nullable();
            $t->unsignedBigInteger('added_by')->nullable();
            $t->timestamps();
        });

        Schema::create('design_systems', function (Blueprint $t) {
            $t->id();
            $t->string('designable_type');
            $t->unsignedBigInteger('designable_id');
            $t->text('visual_direction')->nullable();
            $t->timestamps();
        });

        Schema::create('design_system_colors', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('design_system_id');
            $t->string('hex_code');
            $t->integer('order_index')->default(0);
            $t->timestamps();
        });

        Schema::create('design_system_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('design_system_id');
            $t->string('category')->nullable();
            $t->string('label')->nullable();
            $t->string('url')->nullable();
            $t->string('service_type')->nullable();
            $t->timestamps();
        });

        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ormawa_id')->nullable();
            $t->string('type')->default('acara');
            $t->unsignedBigInteger('event_id')->nullable();
            $t->unsignedBigInteger('division_id')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->unsignedBigInteger('pic_id')->nullable();
            $t->integer('pic_task_number')->nullable();
            $t->unsignedBigInteger('coordinator_id')->nullable();
            $t->dateTime('deadline')->nullable();
            $t->string('priority')->default('sedang');
            $t->string('stage')->default('pra_acara');
            $t->string('status')->default('belum_dimulai');
            $t->string('approval_status')->default('pending');
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->text('revision_notes')->nullable();
            $t->text('stuck_notes')->nullable();
            $t->boolean('is_archived')->default(false);
            $t->text('copywriting')->nullable();
            $t->string('result_design_url')->nullable();
            $t->string('source_link')->nullable();
            $t->string('category')->nullable();
            $t->string('subcategory')->nullable();
            $t->string('category_key')->nullable();
            $t->string('subcategory_key')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->text('redaction_links')->nullable();
            $t->text('design_ref_links')->nullable();
            $t->text('drive_ref_links')->nullable();
            $t->text('color_palette')->nullable();
            $t->text('visual_direction')->nullable();
            $t->boolean('archive_enabled')->default(true);
            $t->boolean('reference_candidate_enabled')->default(false);
            $t->boolean('requires_file')->default(false);
            $t->boolean('requires_source_link')->default(false);
            $t->string('design_kit_source')->nullable();
            $t->text('visual_direction_override')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('task_pics', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('task_id');
            $t->unsignedBigInteger('user_id');
            $t->boolean('is_primary')->default(true);
            $t->timestamps();
        });

        Schema::create('task_checklists', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('task_id');
            $t->string('label');
            $t->boolean('is_done')->default(false);
            $t->unsignedBigInteger('done_by')->nullable();
            $t->dateTime('done_at')->nullable();
            $t->integer('order_index')->default(0);
            $t->timestamps();
        });

        Schema::create('task_uploads', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('task_id');
            $t->integer('version_number')->default(1);
            $t->string('file_url')->nullable();
            $t->string('source_link')->nullable();
            $t->string('output_type')->default('link');
            $t->text('notes')->nullable();
            $t->boolean('is_final_candidate')->default(true);
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->timestamps();
        });

        Schema::create('task_status_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('task_id');
            $t->string('from_status')->nullable();
            $t->string('to_status');
            $t->unsignedBigInteger('changed_by');
            $t->string('source')->default('web');
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('task_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('task_id');
            $t->string('link_type')->nullable();
            $t->string('label')->nullable();
            $t->string('url')->nullable();
            $t->timestamps();
        });

        Schema::create('design_references', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ormawa_id')->nullable();
            $t->unsignedBigInteger('division_id')->nullable();
            $t->string('title');
            $t->integer('year')->nullable();
            $t->string('event_name')->nullable();
            $t->string('division_name')->nullable();
            $t->string('design_type')->nullable();
            $t->string('category')->nullable();
            $t->string('subcategory')->nullable();
            $t->string('drive_url')->nullable();
            $t->string('thumbnail_url')->nullable();
            $t->text('keywords')->nullable();
            $t->text('color_palette')->nullable();
            $t->text('files')->nullable();
            $t->text('style_notes')->nullable();
            $t->string('source')->nullable();
            $t->string('pic_name')->nullable();
            $t->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('whatsapp_logs', function (Blueprint $t) {
            $t->id();
            $t->string('type');
            $t->string('milestone')->nullable();
            $t->string('environment')->default('sandbox');
            $t->unsignedBigInteger('event_id')->nullable();
            $t->unsignedBigInteger('division_id')->nullable();
            $t->unsignedBigInteger('task_id')->nullable();
            $t->string('recipient');
            $t->text('message');
            $t->string('status')->default('sent');
            $t->string('provider')->default('green_api');
            $t->text('response_payload')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->timestamps();
        });
    }

    private function seedIsolatedFixtures(): void
    {
        $ormawa = Ormawa::create(['name' => 'FORKOM KIP', 'short_name' => 'FORKOM', 'slug' => 'forkom']);

        $this->division1 = Division::create(['ormawa_id' => $ormawa->id, 'name' => 'Humas Media', 'slug' => 'humas-media']);
        $this->division2 = Division::create(['ormawa_id' => $ormawa->id, 'name' => 'Acara Kreatif', 'slug' => 'acara-kreatif']);

        $this->admin = User::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division1->id,
            'name' => 'Admin BantuKoor',
            'email' => 'admin@test.local',
            'password' => 'secret123',
            'whatsapp_number' => '628111111111',
            'global_role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->memberA = User::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division1->id,
            'name' => 'Anggota Satu',
            'email' => 'membera@test.local',
            'password' => 'secret123',
            'whatsapp_number' => '628222222222',
            'global_role' => 'anggota',
            'is_active' => true,
        ]);

        $this->memberB = User::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division2->id,
            'name' => 'Anggota Dua',
            'email' => 'memberb@test.local',
            'password' => 'secret123',
            'whatsapp_number' => '628333333333',
            'global_role' => 'anggota',
            'is_active' => true,
        ]);

        $this->event1 = Event::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division1->id,
            'name' => 'Forkom Goes To School',
            'event_date' => Carbon::now('Asia/Makassar')->addDays(5)->format('Y-m-d'),
            'coordinator_id' => $this->admin->id,
            'whatsapp_group_id' => '120363432766465224@g.us',
            'created_by' => $this->admin->id,
        ]);

        $this->event2 = Event::create([
            'ormawa_id' => $ormawa->id,
            'division_id' => $this->division2->id,
            'name' => 'Event Rahasia Dua',
            'event_date' => Carbon::now('Asia/Makassar')->addDays(10)->format('Y-m-d'),
            'coordinator_id' => $this->admin->id,
            'whatsapp_group_id' => '120363999999999999@g.us',
            'created_by' => $this->admin->id,
        ]);

        EventMember::create(['event_id' => $this->event1->id, 'user_id' => $this->memberA->id, 'role_in_event' => 'anggota_sie']);
        EventMember::create(['event_id' => $this->event2->id, 'user_id' => $this->memberB->id, 'role_in_event' => 'anggota_sie']);

        SystemSetting::set('wa_gateway_provider', 'simulation');
        SystemSetting::set('wa_strict_allowlist_enabled', '1');
        SystemSetting::set('wa_allowed_targets', '120363432766465224@g.us');
        SystemSetting::set('wa_webhook_secret', 'test-webhook-secret-999');
        SystemSetting::set('gemini_enabled', '1');
        SystemSetting::set('groq_enabled', '1');
        SystemSetting::set('gemini_model', 'gemini-2.5-flash');
        SystemSetting::set('groq_model', 'openai/gpt-oss-120b');
    }

    private function setAiKeys(?string $geminiKey, ?string $groqKey): void
    {
        config()->set('services.gemini.key', '');
        config()->set('services.groq.key', '');
        SystemSetting::deleteKey('gemini_api_key');
        SystemSetting::deleteKey('groq_api_key');

        if ($geminiKey !== null && $geminiKey !== '') {
            SystemSetting::setSecret('gemini_api_key', $geminiKey);
        }
        if ($groqKey !== null && $groqKey !== '') {
            SystemSetting::setSecret('groq_api_key', $groqKey);
        }
        Cache::forget(AiHealthCheckService::CACHE_KEY_HEALTH);
    }

    public function test_ai_matrix_missing_keys_do_not_call_http(): void
    {
        $this->setAiKeys(null, null);
        Http::fake();

        $health = app(AiHealthCheckService::class)->runHealthChecks(true);
        Http::assertNothingSent();

        $this->assertSame(AiProviderInterface::STATUS_NOT_CONFIGURED, $health['gemini']['status']);
        $this->assertSame(AiProviderInterface::STATUS_NOT_CONFIGURED, $health['groq']['status']);
    }

    public function test_ai_matrix_gemini_not_configured_groq_active(): void
    {
        $this->setAiKeys(null, 'gsk_fake_groq_key');

        Http::fake([
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Jawaban dari Groq'], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        $overview = app(AiProviderManager::class)->getOverview();
        $this->assertSame('gemini', $overview['preferred_provider']);
        $this->assertSame('groq', $overview['active_provider']);

        $res = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Apa tugas saya?', $this->event1);
        $this->assertTrue($res['success']);
        $this->assertSame('groq', $res['provider']);
        $this->assertStringContainsString('Jawaban dari Groq', $res['reply']);
    }

    public function test_ai_matrix_both_ready_prioritizes_gemini(): void
    {
        $this->setAiKeys('AIza_fake_gemini_key', 'gsk_fake_groq_key');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Jawaban dari Gemini']]], 'finishReason' => 'STOP']],
            ], 200),
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Jawaban dari Groq'], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        $res = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Jadwal acara?', $this->event1);
        $this->assertTrue($res['success']);
        $this->assertSame('gemini', $res['provider']);
        $this->assertFalse($res['failover_occurred']);
        $this->assertStringContainsString('Jawaban dari Gemini', $res['reply']);

        $overview = app(AiProviderManager::class)->getOverview();
        $this->assertSame('gemini', $overview['preferred_provider']);
        $this->assertSame('gemini', $overview['active_provider']);
        $this->assertSame('groq', $overview['fallback_provider']);
    }

    public function test_ai_matrix_gemini_timeout_failover_to_groq_and_recover(): void
    {
        $this->setAiKeys('AIza_fake_gemini_key', 'gsk_fake_groq_key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => fn () => throw new ConnectionException('Connection timed out'),
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Failover Groq OK'], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        $res = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Halo?', $this->event1);
        $this->assertTrue($res['success']);
        $this->assertSame('groq', $res['provider']);
        $this->assertTrue($res['failover_occurred']);

        $overview = app(AiProviderManager::class)->getOverview();
        $this->assertSame('gemini', $overview['preferred_provider']);
        $this->assertSame(AiProviderInterface::STATUS_TIMEOUT, $overview['providers']['gemini']['status']);
        $this->assertSame('groq', $overview['active_provider']);
    }

    public function test_ai_matrix_gemini_rate_limit_failover_to_groq(): void
    {
        $this->setAiKeys('AIza_fake_gemini_key', 'gsk_fake_groq_key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Resource exhausted']], 429, ['Retry-After' => '60']),
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Groq 429 backup'], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        $res429 = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Halo 429?', $this->event1);
        $this->assertTrue($res429['success']);
        $this->assertSame('groq', $res429['provider']);
        $this->assertSame(AiProviderInterface::STATUS_RATE_LIMITED, app(AiHealthCheckService::class)->getAllStatuses()['gemini']['status']);
    }

    public function test_ai_matrix_gemini_auth_error_failover_to_groq_and_recovery(): void
    {
        $this->setAiKeys('AIza_fake_gemini_key', 'gsk_fake_groq_key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 401),
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'Groq 401 backup'], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        $res401 = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Halo 401?', $this->event1);
        $this->assertTrue($res401['success']);
        $this->assertSame('groq', $res401['provider']);
        $this->assertSame(AiProviderInterface::STATUS_AUTH_ERROR, app(AiHealthCheckService::class)->getAllStatuses()['gemini']['status']);

        // Gemini Recovers -> probeProvider overrides Auth Error once fixed
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'OK']]], 'finishReason' => 'STOP']],
            ], 200),
        ]);
        $probe = app(AiHealthCheckService::class)->probeProvider('gemini');
        $this->assertTrue($probe['success']);
        $this->assertSame('gemini', app(AiProviderManager::class)->getOverview()['active_provider']);
    }

    public function test_ai_matrix_both_unavailable_and_malformed_returns_deterministic_fallback(): void
    {
        $this->setAiKeys('AIza_fake_gemini_key', 'gsk_fake_groq_key');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response('<html>502 Bad Gateway</html>', 502),
            'api.groq.com/*' => Http::response(['unexpected' => 'malformed'], 200),
        ]);

        $res = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Kapan acara?', $this->event1);
        $this->assertFalse($res['success']);
        $this->assertSame('none', $res['provider']);
        $this->assertStringContainsString('sedang tidak tersedia', $res['reply']);
        $this->assertStringContainsString('!bk tugas saya', $res['reply']);
    }

    public function test_ai_shared_quota_and_health_check_isolation(): void
    {
        $this->setAiKeys('AIza_fake_gemini_key', 'gsk_fake_groq_key');
        Http::fake([
            'generativelanguage.googleapis.com/*' => fn () => throw new ConnectionException('Timeout'),
            'api.groq.com/*' => Http::response([
                'choices' => [['message' => ['content' => 'OK quota'], 'finish_reason' => 'stop']],
            ], 200),
        ]);

        // Failover dari Gemini ke Groq hanya dihitung 1x per pertanyaan user
        $first = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Tanya 1', $this->event1);
        $this->assertSame(1, $first['quota_used']);

        // Health check TIDAK boleh menambah kuota user
        app(AiHealthCheckService::class)->runHealthChecks(true);

        $second = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Tanya 2', $this->event1);
        $this->assertSame(2, $second['quota_used']);

        // Habiskan sampai 10, ke-11 ditolak
        for ($i = 3; $i <= 10; $i++) {
            app(GroqBotAssistantService::class)->answerQuestion($this->memberA, "Tanya {$i}", $this->event1);
        }
        $eleventh = app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Tanya 11', $this->event1);
        $this->assertFalse($eleventh['success']);
        $this->assertTrue((bool) ($eleventh['rate_limited'] ?? false));
    }

    public function test_ai_context_prevents_cross_event_leakage_and_masks_keys_on_settings(): void
    {
        Task::create([
            'name' => 'Tugas Rahasia Event Dua',
            'type' => 'acara',
            'event_id' => $this->event2->id,
            'division_id' => $this->division2->id,
            'pic_id' => $this->memberB->id,
            'status' => 'belum_dimulai',
            'created_by' => $this->admin->id,
        ]);

        $this->setAiKeys('dummy-gemini-secret-placeholder-12345', 'dummy-groq-secret-placeholder-98765');

        $capturedPrompt = '';
        Http::fake(function ($request) use (&$capturedPrompt) {
            $capturedPrompt = json_encode($request->data());

            return Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Respon aman']]], 'finishReason' => 'STOP']],
            ], 200);
        });

        app(GroqBotAssistantService::class)->answerQuestion($this->memberA, 'Lihat semua tugas', $this->event1);
        $this->assertStringNotContainsString('Tugas Rahasia Event Dua', $capturedPrompt);
        $this->assertStringNotContainsString('dummy-gemini-secret', $capturedPrompt);
        $this->assertStringNotContainsString('dummy-groq-secret', $capturedPrompt);

        // Settings endpoint tidak boleh membocorkan API key plaintext ke frontend
        $settingsRes = $this->actingAs($this->admin, 'sanctum')->getJson('/api/settings/whatsapp');
        $settingsRes->assertStatus(200);
        $body = $settingsRes->getContent();
        $this->assertStringNotContainsString('dummy-gemini-secret-placeholder-12345', $body);
        $this->assertStringNotContainsString('dummy-groq-secret-placeholder-98765', $body);

        // Role non-super_admin tidak boleh menerima secret webhook/cron/AI key masked
        $koor = User::create([
            'ormawa_id' => $this->division1->ormawa_id,
            'division_id' => $this->division1->id,
            'name' => 'Koor Test',
            'email' => 'koortest@bantukoor.test',
            'password' => bcrypt('secret'),
            'global_role' => 'koordinator_divisi',
            'is_active' => true,
        ]);
        $koorRes = $this->actingAs($koor, 'sanctum')->getJson('/api/settings/whatsapp');
        $koorRes->assertStatus(200);
        $this->assertNull($koorRes->json('data.cron_secret_token'));
        $this->assertNull($koorRes->json('data.cron_url'));
        $this->assertNull($koorRes->json('data.wa_webhook_secret'));
        $this->assertNull($koorRes->json('data.webhook_url'));
        $this->assertNull($koorRes->json('data.gemini_api_key_masked'));
        $this->assertNull($koorRes->json('data.groq_api_key_masked'));
    }

    public function test_whatsapp_bot_hardening_webhook_ambiguity_and_dry_run_simulator(): void
    {
        $task1 = Task::create([
            'name' => 'Desain Poster Event 1',
            'type' => 'acara',
            'event_id' => $this->event1->id,
            'division_id' => $this->division1->id,
            'pic_id' => $this->memberA->id,
            'status' => 'belum_dimulai',
            'created_by' => $this->admin->id,
        ]);

        $taskEvent2 = Task::create([
            'name' => 'Banner Event Dua',
            'type' => 'acara',
            'event_id' => $this->event2->id,
            'division_id' => $this->division2->id,
            'pic_id' => $this->memberB->id,
            'status' => 'belum_dimulai',
            'created_by' => $this->admin->id,
        ]);

        // 1. Webhook secret invalid -> 401
        $badWebhook = $this->postJson('/api/webhooks/whatsapp/green-api?secret=wrong', ['typeWebhook' => 'incomingMessageReceived']);
        $badWebhook->assertStatus(401);

        // 2. Quoted multi-#ID tidak boleh menebak ID pertama
        $bot = app(WhatsappBotService::class);
        $multiQuoteSim = $bot->handleSimulation(
            $this->memberA,
            '!bk status in_progress',
            "1. *#{$task1->id}* Poster\n2. *#{$taskEvent2->id}* Banner",
            '120363432766465224@g.us',
            false,
            'auto',
            true
        );
        $this->assertStringContainsString('Memiliki Beberapa Jobdesk', $multiQuoteSim['reply']);

        // 3. Cross-event guess #ID ditolak
        $crossScopeSim = $bot->handleSimulation(
            $this->memberA,
            "!bk detail #{$taskEvent2->id}",
            null,
            '120363432766465224@g.us',
            false,
            'auto',
            true
        );
        $this->assertStringContainsString('Akses Lintas Acara Ditolak', $crossScopeSim['reply']);

        // 4. Dry-run simulator pada perintah mutasi TIDAK boleh mengubah DB
        $simMutation = $this->actingAs($this->admin, 'sanctum')->postJson('/api/settings/whatsapp/simulate-bot', [
            'message' => "!bk status #{$task1->id} in_progress",
            'group_id' => '120363432766465224@g.us',
            'dry_run' => true,
        ]);
        $simMutation->assertStatus(200);
        $simMutation->assertJsonPath('data.is_dry_run', true);
        $this->assertSame('belum_dimulai', $task1->fresh()->status);

        // 5. Nomor WA duplikat / ambigu (08222222222 === 628222222222) ditolak webhook
        User::create([
            'name' => 'Kloning Nomor',
            'email' => 'clone@test.local',
            'password' => 'secret',
            'whatsapp_number' => '08222222222',
            'global_role' => 'anggota',
            'is_active' => true,
        ]);
        $ambigWebhook = $this->postJson('/api/webhooks/whatsapp/green-api?secret=test-webhook-secret-999', [
            'idMessage' => 'DEDUP_AMBIG_1',
            'typeWebhook' => 'incomingMessageReceived',
            'instanceData' => ['wid' => '628999999999@c.us'],
            'senderData' => [
                'chatId' => '120363432766465224@g.us',
                'sender' => '628222222222@c.us',
            ],
            'messageData' => [
                'typeMessage' => 'textMessage',
                'textMessageData' => ['textMessage' => '!bk tugas saya'],
            ],
        ]);
        $ambigWebhook->assertStatus(200);
        $this->assertStringContainsString('Ambigu', (string) $ambigWebhook->json('data.message'));
    }

    public function test_calendar_risk_engine_and_export_with_rbac_and_formula_defense(): void
    {
        $overdueTask = Task::create([
            'name' => '=SUM(1+1) Overdue Poster',
            'type' => 'acara',
            'event_id' => $this->event1->id,
            'division_id' => $this->division1->id,
            'pic_id' => $this->memberA->id,
            'coordinator_id' => $this->admin->id,
            'deadline' => Carbon::now('Asia/Makassar')->subDays(2),
            'priority' => 'tinggi',
            'status' => 'stuck',
            'created_by' => $this->admin->id,
        ]);

        TaskChecklist::create(['task_id' => $overdueTask->id, 'label' => 'Item 1', 'is_done' => false, 'order_index' => 1]);
        TaskStatusLog::create([
            'task_id' => $overdueTask->id,
            'from_status' => 'belum_dimulai',
            'to_status' => 'stuck',
            'changed_by' => $this->memberA->id,
            'source' => 'web',
            'note' => 'Kendala aset',
        ]);

        Task::create([
            'name' => 'Tugas Sudah Approved Tanpa Checklist',
            'type' => 'acara',
            'event_id' => $this->event1->id,
            'division_id' => $this->division1->id,
            'pic_id' => $this->memberA->id,
            'status' => 'approved',
            'approved_at' => now(),
            'created_by' => $this->admin->id,
        ]);

        // 1. Calendar Endpoint
        $calRes = $this->actingAs($this->admin, 'sanctum')->getJson('/api/calendar');
        $calRes->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, count($calRes->json('data.tasks')));
        $this->assertGreaterThanOrEqual(1, $calRes->json('data.no_deadline_count'));

        // 2. Risk Engine
        $risk = app(RiskEngineService::class)->analyzeForUser($this->admin);
        $this->assertGreaterThanOrEqual(1, $risk['metrics']['at_risk_count']);
        $top = $risk['priority_actions'][0];
        $this->assertSame($overdueTask->id, $top['task_id']);
        $this->assertGreaterThanOrEqual(65, $top['risk_score']);
        $this->assertStringContainsString('Risiko', $top['risk_explanation']);

        // 3. Export RBAC: anggota biasa (tanpa jabatan event) ditolak 403
        $forbiddenExport = $this->actingAs($this->memberA, 'sanctum')->get('/api/reports/export?format=csv');
        $forbiddenExport->assertStatus(403);

        // 4. Super Admin CSV Export & Formula Injection Defense
        $exportService = app(ReportExportService::class);
        $dataset = $exportService->buildDataset($this->admin, ['scope' => 'risk']);
        $this->assertSame("'=SUM(1+1) Overdue Poster", $exportService->sanitizeCellValue('=SUM(1+1) Overdue Poster'));

        // 5. Native OOXML XLSX Export Check
        $xlsxPath = $exportService->generateXlsxFilePath($dataset);
        $this->assertFileExists($xlsxPath);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($xlsxPath) === true);
        $sheet1Xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2Xml = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        @unlink($xlsxPath);

        $this->assertIsString($sheet1Xml);
        $this->assertStringContainsString('&apos;=SUM(1+1) Overdue Poster', $sheet1Xml);
        $this->assertIsString($sheet2Xml);
        $this->assertStringContainsString('Forkom Goes To School', $sheet2Xml);
    }

    public function test_end_to_end_business_workflow_task_lifecycle_in_isolated_db(): void
    {
        // 1. Buat Event QA terisolasi via API
        $eventRes = $this->actingAs($this->admin, 'sanctum')->postJson('/api/events', [
            'ormawa_id' => $this->division1->ormawa_id,
            'division_id' => $this->division1->id,
            'name' => 'QA_TEST_BANTUKOOR Event',
            'description' => 'Event workflow E2E terisolasi',
            'event_date' => now('Asia/Makassar')->addDays(10)->format('Y-m-d'),
            'coordinator_id' => $this->admin->id,
            'status' => 'persiapan',
            'members' => [
                ['user_id' => $this->memberA->id, 'role_in_event' => 'anggota_sie', 'sie_name' => 'Publikasi'],
            ],
        ]);
        $eventRes->assertStatus(201);
        $eventId = (int) $eventRes->json('data.id');

        // 2. Buat Jobdesk baru lengkap dengan PIC, Coordinator, Deadline (auto-checklist 6 item)
        $taskRes = $this->actingAs($this->admin, 'sanctum')->postJson('/api/tasks', [
            'ormawa_id' => $this->division1->ormawa_id,
            'type' => 'acara',
            'event_id' => $eventId,
            'division_id' => $this->division1->id,
            'name' => 'Desain Banner E2E QA',
            'description' => 'Banner 3x1 meter',
            'pic_id' => $this->memberA->id,
            'coordinator_id' => $this->admin->id,
            'priority' => 'tinggi',
            'deadline' => now('Asia/Makassar')->addDays(2)->format('Y-m-d H:i:s'),
        ]);
        $taskRes->assertStatus(201);
        $taskId = (int) $taskRes->json('data.id');
        $checklists = $taskRes->json('data.checklists') ?? [];
        $this->assertCount(6, $checklists);

        // 3. PIC ubah status -> sedang_dikerjakan (tolak bypass langsung ke approved)
        $bypassRes = $this->actingAs($this->memberA, 'sanctum')->patchJson("/api/tasks/{$taskId}/status", [
            'status' => 'approved',
        ]);
        $bypassRes->assertStatus(403);

        $progressRes = $this->actingAs($this->memberA, 'sanctum')->patchJson("/api/tasks/{$taskId}/status", [
            'status' => 'sedang_dikerjakan',
            'note' => 'Mulai kerjakan draft awal',
        ]);
        $progressRes->assertStatus(200);
        $this->assertSame('sedang_dikerjakan', $progressRes->json('data.status'));

        // 4. PIC selesaikan checklist pertama
        $firstChecklistId = $checklists[0]['id'];
        $chkRes = $this->actingAs($this->memberA, 'sanctum')->patchJson("/api/tasks/checklists/{$firstChecklistId}", [
            'is_done' => true,
        ]);
        $chkRes->assertStatus(200);
        $this->assertTrue((bool) $chkRes->json('data.is_done'));

        // 5. PIC setor hasil v1 -> menunggu_approval
        $submitV1 = $this->actingAs($this->memberA, 'sanctum')->postJson("/api/tasks/{$taskId}/submit-result", [
            'result_design_url' => 'https://drive.google.com/file/d/qa-v1',
            'notes' => 'Draft pertama selesai',
        ]);
        $submitV1->assertStatus(200);
        $this->assertSame('menunggu_approval', $submitV1->json('data.status'));

        // 6. Koordinator mengembalikan untuk revisi -> need_revision
        $revRes = $this->actingAs($this->admin, 'sanctum')->postJson("/api/tasks/{$taskId}/review", [
            'action' => 'need_revision',
            'revision_notes' => 'Perbesar ukuran font judul',
        ]);
        $revRes->assertStatus(200);
        $this->assertSame('perlu_revisi', $revRes->json('data.status'));
        $this->assertSame('need_revision', $revRes->json('data.approval_status'));

        // 7. PIC setor hasil perbaikan v2 lalu Koordinator approve
        $submitV2 = $this->actingAs($this->memberA, 'sanctum')->postJson("/api/tasks/{$taskId}/submit-result", [
            'result_design_url' => 'https://drive.google.com/file/d/qa-v2',
            'notes' => 'Font judul sudah diperbesar',
        ]);
        $submitV2->assertStatus(200);

        $appRes = $this->actingAs($this->admin, 'sanctum')->postJson("/api/tasks/{$taskId}/review", [
            'action' => 'approve',
        ]);
        $appRes->assertStatus(200);
        $this->assertSame('approved', $appRes->json('data.status'));

        // 8. Verifikasi sinkronisasi progres Event (100%), Risk Engine (0 LOW), Calendar, & Export CSV
        $eventAfter = Event::find($eventId);
        $this->assertSame(100, (int) $eventAfter->progress_percentage);

        $riskRes = $this->actingAs($this->admin, 'sanctum')->getJson("/api/risk-summary?event_id={$eventId}");
        $riskRes->assertStatus(200);
        $this->assertSame(0, (int) $riskRes->json('data.metrics.at_risk_count'));

        $calRes = $this->actingAs($this->admin, 'sanctum')->getJson("/api/calendar?event_id={$eventId}");
        $calRes->assertStatus(200);
        $this->assertCount(1, $calRes->json('data.tasks'));

        $expRes = $this->actingAs($this->admin, 'sanctum')->get("/api/reports/export?format=csv&event_id={$eventId}");
        $expRes->assertStatus(200);
        $this->assertStringContainsString('Desain Banner E2E QA', $expRes->streamedContent());
    }
}
