<?php

namespace Tests\Feature;

use App\Http\Middleware\FinanceNoStore;
use App\Models\Club;
use App\Models\User;
use App\Services\ClubFinanceSecurityService;
use App\Services\ClubMemberHubService;
use App\Services\ClubOnboardingPreviewService;
use App\Services\ClubReceiptExtractionService;
use App\Services\ClubSepaDryRunService;
use App\Services\MemberVisibilityPreviewService;
use App\Support\ClubRolePresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClubMemberFinanceEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_item_1_four_eyes_and_step_up_authentication(): void
    {
        $service = app(ClubFinanceSecurityService::class);
        $club = Club::factory()->create();
        $initiator = User::factory()->create(['password' => Hash::make('SecretPass123!')]);
        $approver = User::factory()->create();

        $this->assertTrue($service->requiresFourEyes(50000, 'sepa_xml_export'));
        $this->assertFalse($service->requiresFourEyes(49999, 'sepa_xml_export'));
        $this->assertTrue($service->requiresFourEyes(0, 'bank_account_update'));

        $this->assertFalse($service->canApproveFourEyes($initiator, $initiator));
        $this->assertTrue($service->canApproveFourEyes($initiator, $approver));

        $failed = $service->verifyStepUpPassword($initiator, $club, 'WrongPass', 'sepa_xml_export');
        $this->assertFalse($failed['verified']);
        $this->assertFalse($service->hasActiveStepUp($initiator, $club));

        $verified = $service->verifyStepUpPassword($initiator, $club, 'SecretPass123!', 'sepa_xml_export');
        $this->assertTrue($verified['verified']);
        $this->assertTrue($service->hasActiveStepUp($initiator, $club));
    }

    public function test_item_2_member_visibility_preview_protects_minors(): void
    {
        $service = app(MemberVisibilityPreviewService::class);
        $club = Club::factory()->create();
        $minor = User::factory()->create();
        $minor->birth_date = now()->subYears(14)->toDateString();
        $minor->guardian_consent_status = 'revoked';

        $preview = $service->buildPreview($club, $minor);

        $this->assertTrue($preview['is_minor']);
        $this->assertTrue($preview['guardian_consent_revoked']);
        $this->assertFalse($preview['perspectives']['public']['fields']['full_name']);
        $this->assertFalse($preview['perspectives']['trainer']['fields']['personal_calendar_events']);
        $this->assertFalse($preview['perspectives']['club_admin']['fields']['member_card_code']);
        $this->assertNotEmpty($preview['youth_protection_notices']);
    }

    public function test_item_3_finance_no_store_middleware_sets_strict_headers(): void
    {
        $middleware = new FinanceNoStore();
        $request = Request::create('/api/v1/clubs/1/finance/security-policy', 'GET');
        $response = $middleware->handle($request, static fn () => new Response('ok', 200));

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertStringContainsString('X-Club-Id', (string) $response->headers->get('Vary'));
    }

    public function test_item_5_member_hub_signs_and_verifies_offline_qr(): void
    {
        $service = app(ClubMemberHubService::class);
        $club = Club::factory()->create();
        $user = User::factory()->create();

        $hub = $service->buildHub($club, $user);

        $this->assertSame('green', $hub['payment_status']['traffic_light']);
        $payload = $hub['member_card']['offline_qr_payload'];
        $verified = $service->verifyOfflineCardPayload($payload);

        $this->assertIsArray($verified);
        $this->assertSame($club->getKey(), $verified['club_id']);
        $this->assertSame($user->getKey(), $verified['user_id']);
        $this->assertNull($service->verifyOfflineCardPayload($payload.'tampered'));
    }

    public function test_item_6_receipt_ocr_extraction_and_duplicate_detection(): void
    {
        $service = app(ClubReceiptExtractionService::class);
        $ocrText = "Sportbedarf Muster GmbH\nDatum: 18.12.2026\nMwSt 19%\nGesamt: 149,95 EUR";

        $first = $service->analyze($ocrText, 'IMG_001.jpg', 'hash-abc', []);
        $this->assertSame('ocr_text', $first['source']);
        $this->assertSame(14995, $first['amount_cents']);
        $this->assertSame('2026-12-18', $first['receipt_date']);
        $this->assertSame(19.0, $first['vat_rate']);
        $this->assertSame('Sportbedarf Muster GmbH', $first['vendor']);
        $this->assertFalse($first['duplicate']['detected']);

        $dup = $service->analyze($ocrText, 'IMG_002.jpg', 'hash-xyz', [
            ['amount_cents' => 14995, 'receipt_date' => '2026-12-18', 'file_hash' => 'hash-abc'],
        ]);
        $this->assertTrue($dup['duplicate']['detected']);
        $this->assertSame('matching_amount_and_date', $dup['duplicate']['reason']);
    }

    public function test_item_7_onboarding_preview_prorates_and_bundles_family(): void
    {
        $service = app(ClubOnboardingPreviewService::class);
        $preview = $service->buildPreview('2026-04-16', [
            ['name' => 'Elternteil', 'is_minor' => false, 'monthly_fee_cents' => 3000],
            ['name' => 'Kind', 'is_minor' => true, 'monthly_fee_cents' => 2000],
        ], 50.0);

        $this->assertTrue($preview['is_family_bundle']);
        $this->assertTrue($preview['requires_guardian_consent']);
        $this->assertSame(4000, $preview['total_regular_monthly_cents']);
        $this->assertSame(2000, $preview['total_prorated_first_month_cents']);
    }

    public function test_item_8_role_presets_flag_high_privilege_permissions(): void
    {
        $presets = collect(ClubRolePresets::all())->keyBy('key');

        $this->assertFalse($presets['auditor_readonly']['high_privilege_warning']);
        $this->assertFalse($presets['department_lead_no_finance']['high_privilege_warning']);
        $this->assertTrue($presets['treasurer_standard']['high_privilege_warning']);
    }

    public function test_item_9_sepa_dry_run_groups_conflicts_and_calculates_ready_total(): void
    {
        $service = app(ClubSepaDryRunService::class);
        $report = $service->evaluate([
            [
                'invoice_id' => 1,
                'invoice_number' => 'INV-1',
                'member_name' => 'Anna',
                'amount_cents' => 5000,
                'paid_amount_cents' => 0,
                'has_mandate' => true,
                'iban' => 'DE89370400440532013000',
            ],
            [
                'invoice_id' => 2,
                'invoice_number' => 'INV-2',
                'member_name' => 'Ben',
                'amount_cents' => 8000,
                'paid_amount_cents' => 2000,
                'has_mandate' => true,
                'iban' => 'DE89370400440532013000',
            ],
            [
                'invoice_id' => 3,
                'invoice_number' => 'INV-3',
                'member_name' => 'Clara',
                'amount_cents' => 4000,
                'has_mandate' => false,
                'iban' => 'DE89370400440532013000',
            ],
            [
                'invoice_id' => 4,
                'invoice_number' => 'INV-4',
                'member_name' => 'David',
                'amount_cents' => 4000,
                'has_mandate' => true,
                'iban' => 'INVALID',
            ],
        ]);

        $this->assertSame('red', $report['traffic_light']);
        $this->assertFalse($report['can_proceed_without_exclusions']);
        $this->assertSame(2, $report['ready_count']);
        $this->assertSame(11000, $report['ready_total_cents']);
        $this->assertCount(1, $report['conflicts']['missing_mandate']);
        $this->assertCount(1, $report['conflicts']['invalid_iban']);
        $this->assertCount(1, $report['conflicts']['partial_payment_open']);
    }
}
