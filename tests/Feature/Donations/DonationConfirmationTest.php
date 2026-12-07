<?php

namespace Tests\Feature\Donations;

use App\Jobs\SendDonationConfirmationJob;
use App\Models\CommunicationLog;
use App\Models\Donation;
use App\Models\DonationCampaign;
use App\Models\Organization;
use App\Services\Donations\DonationConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DonationConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_available_channels_follow_campaign_settings_and_donor_contact(): void
    {
        [$campaign, $donation] = $this->makeDonation([
            'notification_settings' => [
                'email' => true,
                'sms' => true,
                'whatsapp' => true,
            ],
        ], [
            'donor_email' => 'donor@example.com',
            'donor_phone' => '255700000001',
            'status' => Donation::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $channels = app(DonationConfirmationService::class)
            ->availableChannels($donation);

        $this->assertSame(
            [
                CommunicationLog::CHANNEL_EMAIL,
                CommunicationLog::CHANNEL_SMS,
                CommunicationLog::CHANNEL_WHATSAPP,
            ],
            $channels
        );
    }

    public function test_incomplete_donation_does_not_queue_confirmation(): void
    {
        Queue::fake();

        [$campaign, $donation] = $this->makeDonation([
            'notification_settings' => [
                'email' => true,
                'sms' => true,
            ],
        ], [
            'status' => Donation::STATUS_AWAITING_PAYMENT,
        ]);

        $logs = app(DonationConfirmationService::class)
            ->queue($donation, [
                CommunicationLog::CHANNEL_EMAIL,
                CommunicationLog::CHANNEL_SMS,
            ]);

        $this->assertCount(0, $logs);
        $this->assertDatabaseCount('communication_logs', 0);
        Queue::assertNothingPushed();
    }

    public function test_completed_donation_queues_configured_confirmation_channels_once(): void
    {
        Queue::fake();

        [$campaign, $donation] = $this->makeDonation([
            'notification_settings' => [
                'email' => true,
                'sms' => true,
                'whatsapp' => false,
            ],
        ], [
            'donor_email' => 'donor@example.com',
            'donor_phone' => '255700000002',
            'status' => Donation::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $service = app(DonationConfirmationService::class);

        $first = $service->queue($donation, [
            CommunicationLog::CHANNEL_EMAIL,
            CommunicationLog::CHANNEL_SMS,
            CommunicationLog::CHANNEL_WHATSAPP,
        ]);

        $second = $service->queue($donation->fresh(), [
            CommunicationLog::CHANNEL_EMAIL,
            CommunicationLog::CHANNEL_SMS,
        ]);

        $this->assertCount(2, $first);
        $this->assertCount(0, $second);

        $this->assertDatabaseHas('communication_logs', [
            'donation_id' => $donation->id,
            'purpose' => CommunicationLog::PURPOSE_DONATION_CONFIRMATION,
            'channel' => CommunicationLog::CHANNEL_EMAIL,
            'recipient' => 'donor@example.com',
            'status' => CommunicationLog::STATUS_QUEUED,
        ]);

        $this->assertDatabaseHas('communication_logs', [
            'donation_id' => $donation->id,
            'purpose' => CommunicationLog::PURPOSE_DONATION_CONFIRMATION,
            'channel' => CommunicationLog::CHANNEL_SMS,
            'recipient' => '255700000002',
            'status' => CommunicationLog::STATUS_QUEUED,
        ]);

        $this->assertDatabaseMissing('communication_logs', [
            'donation_id' => $donation->id,
            'purpose' => CommunicationLog::PURPOSE_DONATION_CONFIRMATION,
            'channel' => CommunicationLog::CHANNEL_WHATSAPP,
        ]);

        Queue::assertPushed(
            SendDonationConfirmationJob::class,
            2
        );
    }

    public function test_channel_without_required_contact_is_skipped(): void
    {
        Queue::fake();

        [$campaign, $donation] = $this->makeDonation([
            'notification_settings' => [
                'email' => true,
                'sms' => true,
                'whatsapp' => true,
            ],
        ], [
            'donor_email' => null,
            'donor_phone' => null,
            'status' => Donation::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $logs = app(DonationConfirmationService::class)
            ->queue($donation, [
                CommunicationLog::CHANNEL_EMAIL,
                CommunicationLog::CHANNEL_SMS,
                CommunicationLog::CHANNEL_WHATSAPP,
            ]);

        $this->assertCount(0, $logs);
        $this->assertDatabaseCount('communication_logs', 0);
        Queue::assertNothingPushed();
    }

    private function queuedDonationSms(): CommunicationLog
    {
        Queue::fake();

        [, $donation] = $this->makeDonation([
            'notification_settings' => [
                'email' => false,
                'sms' => true,
                'whatsapp' => false,
            ],
        ]);

        return app(DonationConfirmationService::class)
            ->queue($donation, [CommunicationLog::CHANNEL_SMS])
            ->sole();
    }

    private function executeDonationJob(int $logId): void
    {
        (new SendDonationConfirmationJob($logId))->handle(
            app(\App\Services\SmsService::class),
            app(\App\Services\PhoneNumberService::class),
            app(\App\Services\WhatsAppService::class)
        );
    }

    public function test_second_worker_cannot_submit_claimed_donation_message(): void
    {
        $log = $this->queuedDonationSms();

        $this->mock(\App\Services\SmsService::class)
            ->shouldReceive('send')
            ->once()
            ->andReturnUsing(function () use ($log) {
                $this->assertTrue($log->fresh()->isSending());

                $this->executeDonationJob($log->id);

                return ['provider_message_id' => 'synthetic-provider-id'];
            });

        $this->executeDonationJob($log->id);
        $this->executeDonationJob($log->id);

        $this->assertTrue($log->fresh()->isSent());
        $this->assertSame(
            'synthetic-provider-id',
            $log->fresh()->provider_message_id
        );
    }

    public function test_uncertain_donation_delivery_is_not_automatically_resent(): void
    {
        $log = $this->queuedDonationSms();

        $this->mock(\App\Services\SmsService::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException(
                'Synthetic provider timeout'
            ));

        $this->executeDonationJob($log->id);

        $this->assertTrue($log->fresh()->isSending());

        $this->assertSame(
            'Delivery outcome uncertain; reconcile before retrying.',
            $log->fresh()->error
        );

        (new SendDonationConfirmationJob($log->id))
            ->failed(new \RuntimeException('Late queue failure'));

        $this->executeDonationJob($log->id);

        $this->assertTrue($log->fresh()->isSending());
        $this->assertFalse($log->fresh()->canRetry());
    }

    public function test_changed_donor_contact_cannot_receive_old_confirmation(): void
    {
        $log = $this->queuedDonationSms();

        $log->donation->update([
            'donor_phone' => '255700000009',
        ]);

        $this->mock(\App\Services\SmsService::class)
            ->shouldNotReceive('send');

        $this->executeDonationJob($log->id);

        $this->assertTrue($log->fresh()->isFailed());

        $this->assertSame(
            'Donation or recipient is no longer eligible for confirmation.',
            $log->fresh()->error
        );
    }

    public function test_late_donation_failure_preserves_delivered_message(): void
    {
        $log = $this->queuedDonationSms();

        $log->markSent('synthetic-provider-id');
        $log->markDelivered();

        $before = $log->fresh()->getAttributes();

        (new SendDonationConfirmationJob($log->id))
            ->failed(new \RuntimeException('Late failure'));

        $this->assertSame(
            $before,
            $log->fresh()->getAttributes()
        );
    }

    public function test_donation_sms_retry_revalidates_donor_contact(): void
    {
        $log = $this->queuedDonationSms();

        $log->donation->update([
            'donor_phone' => '255700000009',
        ]);

        $sms = $this->mock(\App\Services\SmsService::class);
        $sms->shouldNotReceive('send');

        (new \App\Jobs\RetryCommunicationLogJob($log->id))
            ->handle($sms);

        $this->assertTrue($log->fresh()->isFailed());

        $this->assertSame(
            'Donation or recipient is no longer eligible for confirmation.',
            $log->fresh()->error
        );
    }

    public function test_donation_retry_exhaustion_marks_queued_log_failed(): void
    {
        $log = $this->queuedDonationSms();

        (new \App\Jobs\RetryCommunicationLogJob($log->id))
            ->failed(new \RuntimeException('Synthetic internal secret'));

        $log->refresh();

        $this->assertTrue($log->isFailed());

        $this->assertSame(
            'Donation confirmation delivery failed.',
            $log->error
        );

        $this->assertNotNull($log->failed_at);
    }

    public function test_donation_retry_exhaustion_preserves_uncertain_delivery(): void
    {
        $log = $this->queuedDonationSms();

        $log->markSending();

        $log->update([
            'error' => 'Delivery outcome uncertain; reconcile before retrying.',
        ]);

        $before = $log->fresh()->getAttributes();

        (new \App\Jobs\RetryCommunicationLogJob($log->id))
            ->failed(new \RuntimeException('Late retry failure'));

        $this->assertSame(
            $before,
            $log->fresh()->getAttributes()
        );
    }

    private function makeDonation(
        array $campaignOverrides = [],
        array $donationOverrides = []
    ): array {
        $organization = Organization::query()->create([
            'name' => 'Donation Confirmation Organization',
            'slug' => 'donation-confirmation-organization-' . uniqid(),
        ]);

        $campaign = DonationCampaign::query()->create(array_merge([
            'organization_id' => $organization->id,
            'title' => 'Donation Confirmation Campaign',
            'status' => DonationCampaign::STATUS_ACTIVE,
            'payment_mode' => DonationCampaign::PAYMENT_MODE_PLATFORM,
            'currency' => 'TZS',
            'is_public' => true,
            'notification_settings' => [
                'email' => true,
                'sms' => false,
                'whatsapp' => false,
            ],
        ], $campaignOverrides));

        $donation = Donation::query()->create(array_merge([
            'donation_campaign_id' => $campaign->id,
            'reference' => 'ELV-DON-' . strtoupper(substr(md5(uniqid()), 0, 6)),
            'donor_name' => 'Confirmation Donor',
            'donor_email' => 'default@example.com',
            'donor_phone' => '255700000003',
            'amount' => 20000,
            'currency' => 'TZS',
            'payment_type' => 'platform',
            'status' => Donation::STATUS_COMPLETED,
            'completed_at' => now(),
        ], $donationOverrides));

        return [$campaign, $donation];
    }
}
