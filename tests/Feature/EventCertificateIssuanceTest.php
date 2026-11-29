<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\EventCertificate;
use App\Models\Organization;
use App\Models\User;
use App\Services\EventCertificateAccess;
use App\Services\EventCertificateIssuance;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EventCertificateIssuanceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $status = 'checked_in'): array
    {
        $user = User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => false]);
        $organization = Organization::create(['name' => 'Certificate organization']);
        $event = Event::create(['organization_id' => $organization->id, 'name' => 'Certificate event '.\Illuminate\Support\Str::uuid(), 'status' => Event::STATUS_ACTIVE]);
        app(EventCertificateAccess::class)->configure($user, $event->id, true, 'checked_in');
        $attendee = Attendee::create(['event_id' => $event->id, 'full_name' => 'Test Attendee', 'status' => $status]);
        $template = $event->certificateTemplates()->create([
            'name' => 'Participation', 'width' => 1123, 'height' => 794,
            'definition' => ['version' => 1, 'background_color' => '#FFFFFF', 'elements' => array_map(
                fn ($type) => ['type' => $type, 'x' => 20, 'y' => 20, 'width' => 100, 'height' => 100,
                    'font_size' => 20, 'color' => '#161943', 'font_family' => 'brand', 'font_weight' => 400,
                    'font_style' => 'normal', 'text_align' => 'center', 'line_height' => 1.2],
                ['attendee_name', 'certificate_number', 'qr']
            )],
        ]);
        app(\App\Services\EventCertificatePublishing::class)->publish($user, $event->id, $template->id);

        return [$user, $event, $attendee, $template];
    }

    public function test_preparation_creates_pending_snapshot_and_audit_only(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $this->assertSame(EventCertificate::STATUS_PENDING, $certificate->status);
        $this->assertNull($certificate->issued_at);
        $this->assertNull($certificate->pdf_path);
        $this->assertNull($certificate->issued_by);
        $this->assertSame(64, strlen($certificate->verification_token));
        $this->assertSame('Test Attendee', $certificate->issuance_snapshot['attendee_name']);
        $attendee->update(['full_name' => 'Changed Name']);
        $this->assertSame('Test Attendee', $certificate->fresh()->issuance_snapshot['attendee_name']);
        $this->assertDatabaseHas('event_certificate_audits', [
            'event_certificate_id' => $certificate->id, 'actor_id' => $user->id, 'action' => 'prepared',
        ]);
    }

    public function test_pending_certificate_renders_pdf_without_becoming_issued(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        config(['app.url' => 'https://events.example.com']);
        $pdf = app(\App\Services\EventCertificatePdf::class)->render($certificate, now());

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1000, strlen($pdf));
        $this->assertSame(EventCertificate::STATUS_PENDING, $certificate->fresh()->status);
        $this->assertNull($certificate->fresh()->pdf_path);
        $this->assertNull($certificate->fresh()->issued_at);
    }

    public function test_finalization_stores_pdf_and_enables_public_verification(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $url = route('public.certificates.verify', ['token' => $certificate->verification_token]);
        $this->get($url)->assertNotFound();

        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $this->assertSame(EventCertificate::STATUS_ISSUED, $issued->status);
        $this->assertEquals($user->id, $issued->issued_by);
        $this->assertNotNull($issued->issued_at);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($issued->pdf_path);
        $this->assertStringStartsWith('%PDF-', \Illuminate\Support\Facades\Storage::disk('local')->get($issued->pdf_path));
        $this->assertDatabaseHas('event_certificate_audits', ['event_certificate_id' => $issued->id, 'action' => 'issued']);
        $this->get($url)->assertOk()->assertSee('Valid certificate')->assertSee('Test Attendee');
    }

    public function test_failed_render_leaves_certificate_pending(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        config(['app.url' => 'invalid']);
        try {
            app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
            $this->fail('Invalid URL unexpectedly finalized.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertSame(EventCertificate::STATUS_PENDING, $certificate->fresh()->status);
        $this->assertNull($certificate->fresh()->pdf_path);
        $this->assertDatabaseMissing('event_certificate_audits', ['event_certificate_id' => $certificate->id, 'action' => 'issued']);
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles('certificates'));
    }

    public function test_changed_eligibility_blocks_finalization(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $attendee->update(['status' => 'cancelled']);
        $this->expectException(ModelNotFoundException::class);
        app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
    }

    public function test_bulk_selection_dispatches_one_job_per_eligible_attendee(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture();
        $second = Attendee::create(['event_id' => $event->id, 'full_name' => 'Second attendee', 'status' => 'checked_in']);
        $count = app(\App\Services\EventCertificateBulkIssuance::class)->queue($user, $event->id, $template->id, [$attendee->id, $second->id]);
        $this->assertSame(2, $count);
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\IssueEventCertificate::class, 2);
        \Illuminate\Support\Facades\Bus::assertDispatched(\App\Jobs\IssueEventCertificate::class, fn ($job) =>
            $job->actorId === $user->id && $job->attendeeId === $attendee->id && $job->eventId === $event->id && $job->templateId === $template->id);
        $this->assertDatabaseCount('event_certificates', 0);
    }

    public function test_bulk_selection_rejects_ineligible_attendees_before_dispatch(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture('registered');
        try {
            app(\App\Services\EventCertificateBulkIssuance::class)->queue($user, $event->id, $template->id, [$attendee->id]);
            $this->fail('Ineligible attendee unexpectedly accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('attendees', $exception->errors());
        }
        \Illuminate\Support\Facades\Bus::assertNotDispatched(\App\Jobs\IssueEventCertificate::class);
    }

    public function test_queued_issuance_can_be_replayed_without_duplicate_certificate(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $job = new \App\Jobs\IssueEventCertificate($user->id, $event->id, $attendee->id, $template->id, 'checked_in');
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        $this->assertDatabaseCount('event_certificates', 1);
        $this->assertDatabaseHas('event_certificates', ['attendee_id' => $attendee->id, 'status' => 'issued']);
    }

    public function test_batch_recovery_is_read_only_by_default_and_flags_stale_items_on_apply(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture();
        app(\App\Services\EventCertificateBulkIssuance::class)->queue($user, $event->id, $template->id, [$attendee->id]);
        $item = \Illuminate\Support\Facades\DB::table('event_certificate_batch_items')->first();
        \Illuminate\Support\Facades\DB::table('event_certificate_batch_items')->where('id', $item->id)->update(['updated_at' => now()->subHours(3)]);
        $recovery = app(\App\Services\EventCertificateBatchRecovery::class);
        $this->assertSame(1, $recovery->inspect($event->id)['stale']);
        $this->assertDatabaseHas('event_certificate_batch_items', ['id' => $item->id, 'status' => 'queued']);
        $this->assertSame(1, $recovery->inspect($event->id, true)['marked_failed']);
        $this->assertDatabaseHas('event_certificate_batch_items', ['id' => $item->id, 'status' => 'failed', 'failure_code' => 'stale_review_required']);
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\IssueEventCertificate::class, 1);
    }

    public function test_batch_recovery_reconciles_already_issued_certificate(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture();
        app(\App\Services\EventCertificateBulkIssuance::class)->queue($user, $event->id, $template->id, [$attendee->id]);
        $item = \Illuminate\Support\Facades\DB::table('event_certificate_batch_items')->first();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        \Illuminate\Support\Facades\DB::table('event_certificate_batch_items')->where('id', $item->id)->update(['status' => 'processing', 'updated_at' => now()->subHours(3)]);
        $result = app(\App\Services\EventCertificateBatchRecovery::class)->inspect($event->id, true);
        $this->assertSame(1, $result['reconciled']);
        $this->assertDatabaseHas('event_certificate_batch_items', ['id' => $item->id, 'status' => 'issued']);
        $this->assertDatabaseCount('event_certificates', 1);
    }

    public function test_batch_retry_only_dispatches_failed_recipients(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture();
        $second = Attendee::create(['event_id' => $event->id, 'full_name' => 'Second attendee', 'status' => 'checked_in']);
        app(\App\Services\EventCertificateBulkIssuance::class)->queue($user, $event->id, $template->id, [$attendee->id, $second->id]);
        $batch = \Illuminate\Support\Facades\DB::table('event_certificate_batches')->first();
        \Illuminate\Support\Facades\DB::table('event_certificate_batch_items')->where('attendee_id', $attendee->id)->update(['status' => 'failed']);
        $this->assertSame(1, app(\App\Services\EventCertificateBatchRetry::class)->retry($user, $event->id, $batch->id));
        $this->assertDatabaseHas('event_certificate_batch_items', ['attendee_id' => $attendee->id, 'status' => 'queued']);
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\IssueEventCertificate::class, 3);
    }

    public function test_revocation_preserves_pdf_and_invalidates_public_verification(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $url = route('public.certificates.verify', ['token' => $issued->verification_token]);
        $original = \Illuminate\Support\Facades\Storage::disk('local')->get($issued->pdf_path);
        $revoked = app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $issued->id, 'Issued to the wrong participant.');
        $this->assertSame('revoked', $revoked->status);
        $this->assertNotNull($revoked->revoked_at);
        $this->assertSame($issued->verification_token, $revoked->verification_token);
        $this->assertSame($issued->certificate_number, $revoked->certificate_number);
        $this->assertSame($original, \Illuminate\Support\Facades\Storage::disk('local')->get($revoked->pdf_path));
        $this->assertDatabaseHas('event_certificate_audits', ['event_certificate_id' => $issued->id, 'actor_id' => $user->id, 'action' => 'revoked']);
        $this->get($url)->assertOk()->assertSee('Revoked certificate')->assertDontSee('Issued to the wrong participant.');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $issued->id, 'Another revocation reason.');
    }

    public function test_pending_certificate_cannot_be_revoked(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $certificate->id, 'Invalid pending certificate.');
    }

    public function test_gate_staff_cannot_revoke_certificates(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $gate = User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => true]);
        try {
            app(\App\Services\EventCertificateRevocation::class)->revoke($gate, $event->id, $certificate->id, 'Unauthorized revocation attempt.');
            $this->fail('Gate staff unexpectedly authorized.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_revocation_requires_meaningful_reason(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $this->expectException(ValidationException::class);
        app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $certificate->id, '  ');
    }

    public function test_delivery_reservation_encrypts_destination_and_prevents_duplicate_channel(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['email' => 'recipient@example.com']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $service = app(\App\Services\EventCertificateDelivery::class);
        $id = $service->reserve($user, $event->id, $issued->id, 'email');
        $record = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('id', $id)->first();
        $this->assertSame('queued', $record->status);
        $this->assertNotSame('recipient@example.com', $record->recipient_encrypted);
        $this->assertSame('recipient@example.com', \Illuminate\Support\Facades\Crypt::decryptString($record->recipient_encrypted));
        $this->expectException(ValidationException::class);
        $service->reserve($user, $event->id, $issued->id, 'email');
    }

    public function test_pending_certificate_cannot_be_reserved_for_delivery(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $certificate->id, 'email');
    }

    public function test_signed_certificate_download_expires_and_revocation_blocks_access(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $url = app(\App\Services\EventCertificateDownloadLink::class)->generate($issued);
        $this->get(route('public.certificates.download', ['certificate' => $issued->id]))->assertForbidden();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->travel(31)->days();
        $this->get($url)->assertForbidden();
        $this->travelBack();
        app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $issued->id, 'Certificate no longer valid.');
        $this->get($url)->assertNotFound();
    }

    public function test_short_download_token_is_hashed_expires_and_rejects_revocation(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $url = app(\App\Services\EventCertificateDownloadLink::class)->short($issued);
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->assertSame(24, strlen($token));
        $this->assertDatabaseHas('event_certificate_download_tokens', ['event_certificate_id' => $issued->id, 'token_hash' => hash('sha256', $token)]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->travel(31)->days();
        $this->get($url)->assertNotFound();
        $this->travelBack();
        app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $issued->id, 'Certificate no longer valid.');
        $this->get($url)->assertNotFound();
    }

    public function test_sms_delivery_submits_once_and_records_provider_reference(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['phone' => '255712345678']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $id = app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'sms');
        $this->mock(\App\Services\SmsService::class, function ($mock) {
            $mock->shouldReceive('normalizeRecipient')->once()->andReturn('255712345678');
            $mock->shouldReceive('send')->once()->with('255712345678', \Mockery::on(fn ($message) => str_contains($message, '/c/')), false)
                ->andReturn(['success' => true, 'provider_message_id' => 'test-reference']);
        });
        $job = new \App\Jobs\DeliverEventCertificate($id);
        $job->handle();
        $job->handle();
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'submitted', 'provider_reference' => 'test-reference']);
    }

    public function test_ambiguous_sms_submission_is_not_retried(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['phone' => '255712345678']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $id = app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'sms');
        $this->mock(\App\Services\SmsService::class, function ($mock) {
            $mock->shouldReceive('normalizeRecipient')->once()->andReturn('255712345678');
            $mock->shouldReceive('send')->once()->andThrow(new \RuntimeException('Provider timeout'));
        });
        $job = new \App\Jobs\DeliverEventCertificate($id);
        $job->handle();
        $job->handle();
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'uncertain', 'failure_code' => 'submission_unconfirmed']);
    }

    public function test_changed_email_prevents_delivery_before_provider_submission(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['email' => 'original@example.com']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $id = app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'email');
        $attendee->update(['email' => 'changed@example.com']);
        \Illuminate\Support\Facades\Mail::shouldReceive('send')->never();
        (new \App\Jobs\DeliverEventCertificate($id))->handle();
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'failed', 'failure_code' => 'preflight_failed']);
    }

    public function test_delivery_retry_dispatches_only_confirmed_preflight_failure(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['email' => 'recipient@example.com']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $id = app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'email');
        \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('id', $id)
            ->update(['status' => 'failed', 'failure_code' => 'preflight_failed']);
        app(\App\Services\EventCertificateDeliveryRetry::class)->retry($user, $event->id, $issued->id, 'email');
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'queued', 'failure_code' => null]);
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\DeliverEventCertificate::class, 1);
        try {
            app(\App\Services\EventCertificateDeliveryRetry::class)->retry($user, $event->id, $issued->id, 'email');
            $this->fail('Duplicate retry unexpectedly accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\DeliverEventCertificate::class, 1);
    }

    public function test_delivery_retry_rejects_uncertain_submission(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['email' => 'recipient@example.com']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $id = app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'email');
        \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('id', $id)
            ->update(['status' => 'uncertain', 'failure_code' => 'submission_unconfirmed']);
        try {
            app(\App\Services\EventCertificateDeliveryRetry::class)->retry($user, $event->id, $issued->id, 'email');
            $this->fail('Uncertain submission unexpectedly retried.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        \Illuminate\Support\Facades\Bus::assertNotDispatched(\App\Jobs\DeliverEventCertificate::class);
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'uncertain']);
    }

    public function test_certificate_report_filters_and_summary_are_event_scoped(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        [, $otherEvent, $otherAttendee, $otherTemplate] = $this->fixture();
        $attendee->update(['email' => 'recipient@example.com']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'email');
        app(EventCertificateIssuance::class)->prepare($user, $otherEvent->id, $otherAttendee->id, $otherTemplate->id);
        Attendee::create(['event_id' => $event->id, 'full_name' => 'Outstanding attendee', 'status' => 'checked_in']);

        $this->actingAs($user);
        $page = new \App\Filament\Resources\Events\Pages\EventCertificateReport;
        $page->mount($event->id);
        $summary = $page->summary();
        $this->assertEquals(1, $summary['certificates']['issued']);
        $this->assertArrayNotHasKey('pending', $summary['certificates']);
        $this->assertEquals(1, $summary['outstanding']);
        $this->assertEquals(1, $summary['delivery']['email']['queued']);
        $this->assertSame([$issued->id], $page->records()->getCollection()->pluck('id')->all());
        $page->templateFilter = (string) $otherTemplate->id;
        $this->assertSame(0, $page->records()->total());
        $page->templateFilter = (string) $template->id;
        $page->deliveryFilter = 'sms';
        $this->assertSame(0, $page->records()->total());
        $page->deliveryFilter = 'email';
        $page->issuedFrom = now()->addDay()->toDateString();
        $this->assertSame(0, $page->records()->total());
        $page->issuedFrom = now()->toDateString();
        $this->assertSame(1, $page->records()->total());
        $page->issuedFrom = '2026-02-30';
        $this->assertSame(0, $page->records()->total());
    }

    public function test_certificate_audit_history_is_event_scoped_and_filterable(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        [, $otherEvent, $otherAttendee, $otherTemplate] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $other = app(EventCertificateIssuance::class)->prepare($user, $otherEvent->id, $otherAttendee->id, $otherTemplate->id);
        $this->actingAs($user);
        $page = new \App\Filament\Resources\Events\Pages\EventCertificateAuditHistory;
        $page->mount($event->id);
        $this->assertEquals([$certificate->id], $page->records()->getCollection()->pluck('event_certificate_id')->all());
        $page->actionFilter = 'revoked';
        $this->assertSame(0, $page->records()->total());
        $page->actionFilter = 'prepared';
        $page->search = $other->certificate_number;
        $this->assertSame(0, $page->records()->total());
        $page->search = $certificate->certificate_number;
        $this->assertSame(1, $page->records()->total());
    }

    public function test_delivery_recovery_does_not_dispatch_or_modify_processing_records(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['email' => 'recipient@example.com', 'phone' => '255712345678']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $service = app(\App\Services\EventCertificateDelivery::class);
        $email = $service->reserve($user, $event->id, $issued->id, 'email');
        $sms = $service->reserve($user, $event->id, $issued->id, 'sms');
        \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('id', $email)->update(['updated_at' => now()->subHours(3)]);
        \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('id', $sms)->update(['status' => 'processing', 'updated_at' => now()->subHours(3)]);
        $recovery = app(\App\Services\EventCertificateDeliveryRecovery::class);
        $this->assertSame(['stale_queued' => 1, 'stale_processing' => 1, 'marked_uncertain' => 0], $recovery->inspect($event->id));
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $email, 'status' => 'queued']);
        $this->assertSame(1, $recovery->inspect($event->id, true)['marked_uncertain']);
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $email, 'status' => 'uncertain']);
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $sms, 'status' => 'processing']);
        \Illuminate\Support\Facades\Bus::assertNotDispatched(\App\Jobs\DeliverEventCertificate::class);
    }

    public function test_bulk_issuance_rejects_overlapping_unfinished_batches(): void
    {
        \Illuminate\Support\Facades\Bus::fake();
        config(['queue.default' => 'database']);
        [$user, $event, $attendee, $template] = $this->fixture();
        $service = app(\App\Services\EventCertificateBulkIssuance::class);
        $this->assertSame(1, $service->queue($user, $event->id, $template->id, [$attendee->id]));
        try {
            $service->queue($user, $event->id, $template->id, [$attendee->id]);
            $this->fail('Duplicate batch unexpectedly accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('attendees', $exception->errors());
        }
        $this->assertDatabaseCount('event_certificate_batches', 1);
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\IssueEventCertificate::class, 1);
    }

    public function test_certificate_sms_reservation_normalizes_local_number(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['phone' => '0712 345 678']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $id = app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'sms');
        $row = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('id', $id)->first();
        $this->assertSame('255712345678', \Illuminate\Support\Facades\Crypt::decryptString($row->recipient_encrypted));
    }

    public function test_certificate_issuance_uses_configured_queue(): void
    {
        config(['queue.certificate_queue' => 'certificates']);
        $job = new \App\Jobs\IssueEventCertificate(1, 2, 3, 4, 'checked_in');
        $this->assertSame('certificates', $job->queue);
        config(['queue.certificate_queue' => 'default']);
        $this->assertSame('default', (new \App\Jobs\IssueEventCertificate(1, 2, 3, 4, 'checked_in'))->queue);
    }

    public function test_expired_download_token_cleanup_preserves_active_links_and_certificates(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $links = app(\App\Services\EventCertificateDownloadLink::class);
        $expired = $links->short($issued);
        $active = $links->short($issued);
        $expiredHash = hash('sha256', basename(parse_url($expired, PHP_URL_PATH)));
        $activeHash = hash('sha256', basename(parse_url($active, PHP_URL_PATH)));
        \Illuminate\Support\Facades\DB::table('event_certificate_download_tokens')->where('token_hash', $expiredHash)
            ->update(['expires_at' => now()->subMinute()]);
        $this->artisan('certificates:prune-download-tokens')->assertExitCode(0);
        $this->assertDatabaseHas('event_certificate_download_tokens', ['token_hash' => $expiredHash]);
        $this->artisan('certificates:prune-download-tokens', ['--apply' => true])->assertExitCode(0);
        $this->assertDatabaseMissing('event_certificate_download_tokens', ['token_hash' => $expiredHash]);
        $this->assertDatabaseHas('event_certificate_download_tokens', ['token_hash' => $activeHash]);
        $this->assertDatabaseHas('event_certificates', ['id' => $issued->id, 'status' => 'issued']);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($issued->pdf_path);
        $this->get($active)->assertOk();
    }

    public function test_finalization_rechecks_eligibility_after_rendering_and_removes_uncommitted_pdf(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $renderer = app(\App\Services\EventCertificatePdf::class);
        // Mock the final renderer through its container binding using a proxy.
        $this->app->instance(\App\Services\EventCertificatePdf::class, new class($renderer, $attendee) {
            public function __construct(private $renderer, private Attendee $attendee) {}
            public function render(EventCertificate $certificate, \DateTimeInterface $issuedAt): string
            {
                $bytes = $this->renderer->render($certificate, $issuedAt);
                $this->attendee->update(['status' => 'cancelled']);
                return $bytes;
            }
        });
        try {
            app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
            $this->fail('Changed eligibility unexpectedly accepted.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(EventCertificate::STATUS_PENDING, $certificate->fresh()->status);
        }
        $this->assertNull($certificate->fresh()->pdf_path);
        $this->assertDatabaseMissing('event_certificate_audits', ['event_certificate_id' => $certificate->id, 'action' => 'issued']);
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles('certificates'));
    }

    public function test_competing_finalization_preserves_winning_pdf_and_single_issuance_audit(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $renderer = app(\App\Services\EventCertificatePdf::class);
        $this->app->instance(\App\Services\EventCertificatePdf::class, new class($renderer, $user, $event) {
            public function __construct(private $renderer, private User $user, private Event $event) {}
            public function render(EventCertificate $certificate, \DateTimeInterface $issuedAt): string
            {
                $bytes = $this->renderer->render($certificate, $issuedAt);
                app()->instance(\App\Services\EventCertificatePdf::class, $this->renderer);
                app(\App\Services\EventCertificateFinalization::class)->finalize($this->user, $this->event->id, $certificate->id);
                return $bytes;
            }
        });
        try {
            app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
            $this->fail('Competing finalization unexpectedly accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $issued = $certificate->fresh();
        $this->assertSame(EventCertificate::STATUS_ISSUED, $issued->status);
        $this->assertDatabaseCount('event_certificates', 1);
        $this->assertSame(1, $issued->audits()->where('action', 'issued')->count());
        $this->assertSame([$issued->pdf_path], \Illuminate\Support\Facades\Storage::disk('local')->allFiles('certificates'));
        $this->assertStringStartsWith('%PDF-', \Illuminate\Support\Facades\Storage::disk('local')->get($issued->pdf_path));
    }

    public function test_orphan_inspection_preserves_issued_and_revoked_pdfs_and_classifies_event_files(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        [$user, $event, $attendee, $template] = $this->fixture();
        $second = Attendee::create(['event_id' => $event->id, 'full_name' => 'Second attendee', 'status' => 'checked_in']);
        $otherEvent = Event::create(['organization_id' => $event->organization_id, 'name' => 'Other certificate event '.\Illuminate\Support\Str::uuid(), 'status' => Event::STATUS_ACTIVE]);
        $issuance = app(EventCertificateIssuance::class);
        $finalization = app(\App\Services\EventCertificateFinalization::class);
        $first = $issuance->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = $finalization->finalize($user, $event->id, $first->id);
        $secondRecord = $issuance->prepare($user, $event->id, $second->id, $template->id);
        $revoked = $finalization->finalize($user, $event->id, $secondRecord->id);
        app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $revoked->id, 'Synthetic revocation for orphan inspection.');
        $prefix = 'certificates/event-'.$event->id.'/certificate-'.$issued->id.'/';
        $old = $prefix.\Illuminate\Support\Str::uuid().'.pdf';
        $recent = $prefix.\Illuminate\Support\Str::uuid().'.pdf';
        $unknown = $prefix.'unknown.txt';
        $foreign = 'certificates/event-'.$otherEvent->id.'/certificate-999/'.\Illuminate\Support\Str::uuid().'.pdf';
        foreach ([$old, $recent, $unknown, $foreign] as $path) {
            $this->assertTrue($disk->put($path, 'Synthetic diagnostic file'));
        }
        foreach ([$old, $issued->pdf_path, $revoked->pdf_path, $foreign] as $path) {
            $this->assertTrue(touch($disk->path($path), now()->subDays(2)->timestamp));
        }
        clearstatcache();
        $files = $disk->allFiles('certificates');
        $before = [];
        foreach ($files as $path) {
            $before[$path] = hash('sha256', $disk->get($path));
        }
        $result = app(\App\Services\EventCertificateOrphanInspection::class)->inspect($event->id);
        $this->assertSame([
            'examined' => 5, 'referenced' => 2, 'recent' => 1,
            'orphan_candidates' => 1, 'unrecognized' => 1,
        ], $result);
        $this->assertSame($files, $disk->allFiles('certificates'));
        foreach ($before as $path => $hash) {
            $this->assertSame($hash, hash('sha256', $disk->get($path)));
        }
        $this->assertSame(EventCertificate::STATUS_ISSUED, $issued->fresh()->status);
        $this->assertSame(EventCertificate::STATUS_REVOKED, $revoked->fresh()->status);
        $this->assertSame(1, app(\App\Services\EventCertificateOrphanInspection::class)->inspect($otherEvent->id)['orphan_candidates']);
    }

    public function test_orphan_inspection_command_rejects_unknown_event(): void
    {
        $this->artisan('certificates:inspect-orphan-pdfs', ['event' => 'invalid'])->assertExitCode(1);
    }

    private function submittedSmsForReport(): array
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        config([
            'services.elive_sms.base_url' => 'https://message.elive.co.tz/api/v1/vendor/message',
            'services.elive_sms.delivery_report_path' => '/deliver/{shootId}',
            'services.elive_sms.api_key' => 'synthetic-key',
            'services.elive_sms.api_secret' => 'synthetic-secret',
        ]);
        [$user, $event, $attendee, $template] = $this->fixture();
        $attendee->update(['phone' => '255712345678']);
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        $id = app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'sms');
        \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('id', $id)->update([
            'status' => 'submitted', 'provider_reference' => 'test-reference',
            'submitted_at' => now()->subMinutes(10), 'updated_at' => now()->subMinutes(10),
        ]);

        return [$event, $id];
    }

    public function test_sms_report_confirms_delivery_only_once_and_uses_authenticated_get(): void
    {
        [$event, $id] = $this->submittedSmsForReport();
        \Illuminate\Support\Facades\Http::fake(['https://message.elive.co.tz/api/v1/vendor/message/deliver/test-reference' =>
            \Illuminate\Support\Facades\Http::response(['code' => 200, 'success' => true, 'data' => [
                ['mobile' => '+255712345678', 'status' => 'Delivered', 'statusCode' => 'DELIVRD'],
            ]])]);
        $sync = app(\App\Services\EventCertificateSmsDeliverySync::class);
        $this->assertSame(1, $sync->sync($event->id)['delivered']);
        $this->assertSame(0, $sync->sync($event->id)['checked']);
        $record = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->find($id);
        $this->assertSame('delivered', $record->status);
        $this->assertNotNull($record->delivered_at);
        $this->assertNotNull($record->delivery_report_checked_at);
        $this->assertNull($record->undelivered_at);
        $this->assertEquals(1, $record->delivery_report_attempts);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->hasHeader('api_key', 'synthetic-key') && $request->hasHeader('api_secret', 'synthetic-secret'));
    }

    public function test_sms_report_pending_ack_preserves_submission_and_poll_interval(): void
    {
        [$event, $id] = $this->submittedSmsForReport();
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([
            'code' => 200, 'success' => true, 'data' => [['mobile' => '255712345678', 'status' => 'Operator Submitted', 'statusCode' => 'ACK']],
        ])]);
        $sync = app(\App\Services\EventCertificateSmsDeliverySync::class);
        $this->assertSame(1, $sync->sync($event->id)['unchanged']);
        $this->assertSame(0, $sync->sync($event->id)['checked']);
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'submitted',
            'delivered_at' => null, 'undelivered_at' => null, 'delivery_report_attempts' => 1]);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
    }

    public function test_sms_report_confirms_undelivered_without_dispatching_retry(): void
    {
        [$event, $id] = $this->submittedSmsForReport();
        \Illuminate\Support\Facades\Bus::fake();
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([
            'code' => 200, 'success' => true, 'data' => [['mobile' => '255712345678', 'status' => 'Expired']],
        ])]);
        $this->assertSame(1, app(\App\Services\EventCertificateSmsDeliverySync::class)->sync($event->id)['undelivered']);
        $record = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->find($id);
        $this->assertSame('undelivered', $record->status);
        $this->assertSame('provider_undelivered', $record->failure_code);
        $this->assertNotNull($record->undelivered_at);
        $this->assertNull($record->delivered_at);
        \Illuminate\Support\Facades\Bus::assertNothingDispatched();
    }

    public function test_sms_report_rejects_mismatched_recipient_and_preserves_status_on_provider_error(): void
    {
        [$event, $id] = $this->submittedSmsForReport();
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::sequence()
            ->push(['code' => 200, 'success' => true, 'data' => [['mobile' => '255712345679', 'status' => 'Delivered']]])
            ->push([], 503)]);
        $sync = app(\App\Services\EventCertificateSmsDeliverySync::class);
        $this->assertSame(1, $sync->sync($event->id)['mismatched']);
        $this->travel(6)->minutes();
        $this->assertSame(1, $sync->sync($event->id)['unavailable']);
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'submitted',
            'delivered_at' => null, 'undelivered_at' => null, 'delivery_report_attempts' => 2]);
        \Illuminate\Support\Facades\Http::assertSentCount(2);
    }

    public function test_delivery_report_filters_match_same_channel_and_exports_exclude_private_data(): void
    {
        [$event, $id] = $this->submittedSmsForReport();
        $db = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries');
        $delivery = (clone $db)->find($id);
        $user = User::findOrFail($delivery->actor_id);
        $issued = $event->certificates()->findOrFail($delivery->event_certificate_id);
        $issued->attendee->update(['email' => 'private-recipient@example.com']);
        app(\App\Services\EventCertificateDelivery::class)->reserve($user, $event->id, $issued->id, 'email');
        (clone $db)->where('id', $id)->update(['status' => 'delivered', 'delivered_at' => now(),
            'delivery_report_checked_at' => now(), 'delivery_report_attempts' => 2]);
        [, $otherEvent, $otherAttendee, $otherTemplate] = $this->fixture();
        $other = app(EventCertificateIssuance::class)->prepare($user, $otherEvent->id, $otherAttendee->id, $otherTemplate->id);
        $this->actingAs($user);
        $page = new \App\Filament\Resources\Events\Pages\EventCertificateReport;
        $page->mount($event->id);
        $page->deliveryFilter = 'email';
        $page->deliveryStatusFilter = 'delivered';
        $this->assertSame(0, $page->records()->total());
        $page->deliveryFilter = 'sms';
        $this->assertSame(1, $page->records()->total());
        $details = $page->deliveryDetails([$issued->id, $other->id]);
        $this->assertSame([$issued->id], array_keys($details));
        $this->assertSame('delivered', $details[$issued->id]['sms']['status']);
        $this->assertSame(2, $details[$issued->id]['sms']['attempts']);
        $export = new \ReflectionMethod($page, 'exportRows');
        $rows = $export->invoke($page, 500);
        $header = ['Attendee', 'Certificate number', 'Template', 'Status', 'Issued on', 'Revoked on',
            'Email status', 'SMS status', 'SMS confirmed', 'SMS last check', 'SMS checks'];
        $this->assertContains($header, $rows);
        $last = end($rows);
        $this->assertSame($issued->certificate_number, $last[1]);
        $this->assertSame('queued', $last[6]);
        $this->assertSame('delivered', $last[7]);
        $this->assertNotEmpty($last[8]);
        $this->assertNotEmpty($last[9]);
        $this->assertSame(2, $last[10]);
        $json = json_encode($rows);
        foreach (['private-recipient@example.com', '255712345678', 'test-reference', $delivery->recipient_encrypted, $other->certificate_number] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
        $page->deliveryStatusFilter = 'invalid';
        $this->assertSame(0, $page->records()->total());
    }

    public function test_manual_sms_status_check_is_scoped_and_respects_cooldown(): void
    {
        [$event, $id] = $this->submittedSmsForReport();
        $delivery = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->find($id);
        $user = User::findOrFail($delivery->actor_id);
        [, $otherEvent, $otherAttendee, $otherTemplate] = $this->fixture();
        $other = app(EventCertificateIssuance::class)->prepare($user, $otherEvent->id, $otherAttendee->id, $otherTemplate->id);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([
            'code' => 200, 'success' => true, 'data' => [['mobile' => '255712345678', 'status' => 'Operator Submitted', 'statusCode' => 'ACK']],
        ])]);
        \Illuminate\Support\Facades\Bus::fake();
        $this->actingAs($user);
        $page = new \App\Filament\Resources\Events\Pages\EventCertificateManager;
        $page->mount($event->id);
        try {
            $page->refreshSmsDelivery($other->id);
            $this->fail('Cross-event refresh unexpectedly accepted.');
        } catch (ModelNotFoundException $exception) {
            \Illuminate\Support\Facades\Http::assertNothingSent();
        }
        $page->refreshSmsDelivery($delivery->event_certificate_id);
        $page->refreshSmsDelivery($delivery->event_certificate_id);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Bus::assertNothingDispatched();
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $id, 'status' => 'submitted', 'delivery_report_attempts' => 1]);
    }

    public function test_gate_staff_cannot_access_certificate_report_or_refresh(): void
    {
        [$event, $id] = $this->submittedSmsForReport();
        $delivery = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->find($id);
        \Illuminate\Support\Facades\Http::fake();
        $this->actingAs(User::factory()->create(['is_super_admin' => true, 'is_gate_staff' => true]));
        foreach ([new \App\Filament\Resources\Events\Pages\EventCertificateReport,
            new \App\Filament\Resources\Events\Pages\EventCertificateManager] as $page) {
            try {
                $page->mount($event->id);
                $this->fail('Gate staff unexpectedly authorized.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $page = new \App\Filament\Resources\Events\Pages\EventCertificateManager;
        $page->eventId = $event->id;
        try {
            $page->refreshSmsDelivery($delivery->event_certificate_id);
            $this->fail('Gate staff unexpectedly permitted to refresh.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    private function distributionFixture(string $mode = 'automatic', bool $email = true, bool $sms = true, ?string $scheduled = null, bool $contact = true): array
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Bus::fake();
        config(['queue.default' => 'database', 'queue.certificate_distribution_enabled' => true]);
        [$user, $event, $attendee, $template] = $this->fixture();
        if ($contact) {
            $attendee->update(['email' => 'synthetic@example.com', 'phone' => '255712345678']);
        }
        app(\App\Services\EventCertificateDistributionSettings::class)->configure(
            $user, $event->id, true, 'checked_in', $mode, $email, $sms, $scheduled
        );
        $this->travel(2)->seconds();
        $certificate = app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
        $issued = app(\App\Services\EventCertificateFinalization::class)->finalize($user, $event->id, $certificate->id);
        return [$user, $event, $attendee, $issued];
    }

    public function test_automatic_distribution_reserves_each_channel_once_and_audits(): void
    {
        [$user, $event, $attendee, $issued] = $this->distributionFixture();
        $processor = app(\App\Services\EventCertificateDistributionProcessor::class);
        $this->assertSame(2, $processor->process()['queued']);
        $this->assertSame(0, $processor->process()['considered']);
        foreach (['email', 'sms'] as $channel) {
            $this->assertDatabaseHas('event_certificate_deliveries', ['event_certificate_id' => $issued->id, 'channel' => $channel, 'status' => 'queued']);
        }
        $this->assertSame(2, $issued->audits()->where('action', 'distribution_reserved')->count());
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\DeliverEventCertificate::class, 2);
    }

    public function test_global_switch_and_manual_mode_prevent_automatic_distribution(): void
    {
        [$user, $event] = $this->distributionFixture();
        $processor = app(\App\Services\EventCertificateDistributionProcessor::class);
        config(['queue.certificate_distribution_enabled' => false]);
        $this->assertSame(0, $processor->process()['considered']);
        config(['queue.certificate_distribution_enabled' => true]);
        app(\App\Services\EventCertificateDistributionSettings::class)->configure($user, $event->id, true, 'checked_in', 'manual', false, false, null);
        $this->assertSame(0, $processor->process()['considered']);
        \Illuminate\Support\Facades\Bus::assertNothingDispatched();
    }

    public function test_scheduled_distribution_waits_until_due_and_uses_selected_channel(): void
    {
        $scheduled = now()->setTimezone('Africa/Dar_es_Salaam')->addHour()->format('Y-m-d\TH:i');
        [$user, $event, $attendee, $issued] = $this->distributionFixture('scheduled', true, false, $scheduled);
        $processor = app(\App\Services\EventCertificateDistributionProcessor::class);
        $this->assertSame(0, $processor->process()['considered']);
        $this->travel(61)->minutes();
        $this->assertSame(1, $processor->process()['queued']);
        $this->assertDatabaseHas('event_certificate_deliveries', ['event_certificate_id' => $issued->id, 'channel' => 'email']);
        $this->assertDatabaseMissing('event_certificate_deliveries', ['event_certificate_id' => $issued->id, 'channel' => 'sms']);
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\DeliverEventCertificate::class, 1);
    }

    public function test_blocked_distribution_records_reason_and_reconsiders_corrected_contact(): void
    {
        [$user, $event, $attendee, $issued] = $this->distributionFixture('automatic', true, false, null, false);
        $processor = app(\App\Services\EventCertificateDistributionProcessor::class);
        $this->assertSame(1, $processor->process()['blocked']);
        $this->assertDatabaseHas('event_certificate_distribution_attempts', ['event_certificate_id' => $issued->id, 'channel' => 'email', 'status' => 'blocked', 'reason_code' => 'missing_email']);
        $this->assertSame(1, $issued->audits()->where('action', 'distribution_blocked')->count());
        $attendee->update(['email' => 'corrected@example.com']);
        $this->assertSame(0, $processor->process()['considered']);
        $this->travel(16)->minutes();
        $this->assertSame(1, $processor->process()['queued']);
        $this->assertDatabaseHas('event_certificate_distribution_attempts', ['event_certificate_id' => $issued->id, 'channel' => 'email', 'status' => 'queued', 'reason_code' => null]);
        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\DeliverEventCertificate::class, 1);
    }

    public function test_automatic_delivery_worker_rejects_disabled_policy_before_sending(): void
    {
        [$user, $event, $attendee, $issued] = $this->distributionFixture('automatic', false, true);
        $this->assertSame(1, app(\App\Services\EventCertificateDistributionProcessor::class)->process()['queued']);
        $delivery = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('event_certificate_id', $issued->id)->first();
        app(\App\Services\EventCertificateDistributionSettings::class)->configure($user, $event->id, true, 'checked_in', 'manual', false, false, null);
        \Illuminate\Support\Facades\Http::fake();
        \Illuminate\Support\Facades\Mail::shouldReceive('send')->never();
        (new \App\Jobs\DeliverEventCertificate($delivery->id))->handle();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $delivery->id, 'status' => 'failed', 'failure_code' => 'preflight_failed']);
    }

    public function test_distribution_excludes_certificates_issued_before_activation(): void
    {
        [$user, $event, $attendee, $issued] = $this->distributionFixture('manual', false, false);
        $this->travel(2)->seconds();
        app(\App\Services\EventCertificateDistributionSettings::class)->configure($user, $event->id, true, 'checked_in', 'automatic', true, true, null);
        $this->assertSame(0, app(\App\Services\EventCertificateDistributionProcessor::class)->process()['considered']);
        \Illuminate\Support\Facades\Bus::assertNothingDispatched();
    }

    public function test_distribution_settings_reject_automation_without_channel(): void
    {
        [$user, $event] = $this->fixture();
        $this->expectException(ValidationException::class);
        app(\App\Services\EventCertificateDistributionSettings::class)->configure($user, $event->id, true, 'checked_in', 'automatic', false, false, null);
    }

    public function test_same_second_reactivation_invalidates_old_distribution_job(): void
    {
        [$user, $event, $attendee, $issued] = $this->distributionFixture('automatic', false, true);
        $settings = app(\App\Services\EventCertificateDistributionSettings::class);
        $this->freezeTime();
        $first = $settings->configure($user, $event->id, true, 'checked_in', 'automatic', false, true, null);
        $this->assertSame(1, app(\App\Services\EventCertificateDistributionProcessor::class)->process()['queued']);
        $delivery = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('event_certificate_id', $issued->id)->first();
        $settings->configure($user, $event->id, true, 'checked_in', 'manual', false, false, null);
        $second = $settings->configure($user, $event->id, true, 'checked_in', 'automatic', false, true, null);
        $this->assertNotSame($first->distribution_version, $second->distribution_version);
        $this->assertSame($delivery->distribution_version, $first->distribution_version);
        \Illuminate\Support\Facades\Http::fake();
        (new \App\Jobs\DeliverEventCertificate($delivery->id))->handle();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $delivery->id, 'status' => 'failed']);
    }

    public function test_disabling_certificates_clears_automation_even_through_access_service(): void
    {
        [$user, $event] = $this->distributionFixture();
        $access = app(EventCertificateAccess::class);
        $access->configure($user, $event->id, false, 'checked_in');
        $settings = $access->configure($user, $event->id, true, 'checked_in');
        $this->assertSame('manual', $settings->distribution_mode);
        $this->assertNull($settings->distribution_version);
        $this->assertFalse($settings->distribution_email);
        $this->assertFalse($settings->distribution_sms);
        $this->assertSame(0, app(\App\Services\EventCertificateDistributionProcessor::class)->process()['considered']);
        \Illuminate\Support\Facades\Bus::assertNothingDispatched();
    }

    public function test_revoked_certificate_is_excluded_from_distribution(): void
    {
        [$user, $event, $attendee, $issued] = $this->distributionFixture();
        app(\App\Services\EventCertificateRevocation::class)->revoke($user, $event->id, $issued->id, 'Synthetic revocation for testing');
        $this->assertSame(0, app(\App\Services\EventCertificateDistributionProcessor::class)->process()['considered']);
        \Illuminate\Support\Facades\Bus::assertNothingDispatched();
    }

    public function test_cancelled_event_blocks_automatic_distribution(): void
    {
        [$user, $event] = $this->distributionFixture('automatic', false, true);
        $event->forceFill(['status' => Event::STATUS_CANCELLED])->save();
        $this->assertSame(0, app(\App\Services\EventCertificateDistributionProcessor::class)->process()['queued']);
        \Illuminate\Support\Facades\Bus::assertNothingDispatched();
    }

    public function test_worker_rejects_automation_actor_after_gate_staff_permission_change(): void
    {
        [$user, $event, $attendee, $issued] = $this->distributionFixture('automatic', false, true);
        $this->assertSame(1, app(\App\Services\EventCertificateDistributionProcessor::class)->process()['queued']);
        $delivery = \Illuminate\Support\Facades\DB::table('event_certificate_deliveries')->where('event_certificate_id', $issued->id)->first();
        $user->forceFill(['is_gate_staff' => true])->save();
        \Illuminate\Support\Facades\Http::fake();
        (new \App\Jobs\DeliverEventCertificate($delivery->id))->handle();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->assertDatabaseHas('event_certificate_deliveries', ['id' => $delivery->id, 'status' => 'failed']);
    }

    public function test_duplicate_preparation_is_rejected(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $service = app(EventCertificateIssuance::class);
        $service->prepare($user, $event->id, $attendee->id, $template->id);
        $this->expectException(ValidationException::class);
        $service->prepare($user, $event->id, $attendee->id, $template->id);
    }

    public function test_unchecked_attendee_is_ineligible(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture('registered');
        $this->expectException(ModelNotFoundException::class);
        app(EventCertificateIssuance::class)->prepare($user, $event->id, $attendee->id, $template->id);
    }

    public function test_cross_event_attendee_is_rejected(): void
    {
        [$user, $event, $attendee, $template] = $this->fixture();
        $other = Event::create(['organization_id' => $event->organization_id, 'name' => 'Other event', 'status' => Event::STATUS_ACTIVE]);
        $outsider = Attendee::create(['event_id' => $other->id, 'full_name' => 'Other Attendee', 'status' => 'checked_in']);
        $this->expectException(ModelNotFoundException::class);
        app(EventCertificateIssuance::class)->prepare($user, $event->id, $outsider->id, $template->id);
    }
}
