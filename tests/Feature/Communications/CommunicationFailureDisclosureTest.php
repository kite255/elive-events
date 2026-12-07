<?php

namespace Tests\Feature\Communications;

use App\Jobs\SendAutomaticCommunicationJob;
use App\Models\CommunicationLog;
use App\Models\Event;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommunicationFailureDisclosureTest extends TestCase
{
    use RefreshDatabase;

    public function test_permanent_failure_does_not_persist_raw_exception(): void
    {
        $organization = Organization::create([
            'name' => 'Communication security organization',
        ]);

        $event = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Communication security event',
            'status' => Event::STATUS_ACTIVE,
        ]);

        $log = CommunicationLog::create([
            'event_id' => $event->id,
            'channel' => CommunicationLog::CHANNEL_EMAIL,
            'recipient' => 'participant@example.test',
            'subject' => 'Synthetic communication',
            'message' => 'Synthetic test message',
            'purpose' => CommunicationLog::PURPOSE_BADGE_RESEND,
            'status' => CommunicationLog::STATUS_QUEUED,
            'queued_at' => now(),
        ]);

        $job = new SendAutomaticCommunicationJob($log->id);

        $job->failed(new \RuntimeException(
            'SQLSTATE synthetic-secret internal-connection-error'
        ));

        $log->refresh();

        $this->assertSame(
            CommunicationLog::STATUS_FAILED,
            $log->status
        );

        $this->assertSame(
            'Automatic communication job failed. Contact your administrator.',
            $log->error
        );

        $this->assertStringNotContainsString(
            'synthetic-secret',
            $log->error
        );

        $this->assertStringNotContainsString(
            'SQLSTATE',
            $log->error
        );

        $this->assertNotNull($log->failed_at);
    }

    public function test_donation_failure_does_not_persist_raw_exception(): void
    {
        $organization = Organization::create([
            'name' => 'Donation communication security',
        ]);

        $event = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Donation security event',
            'status' => Event::STATUS_ACTIVE,
        ]);

        $log = CommunicationLog::create([
            'event_id' => $event->id,
            'channel' => CommunicationLog::CHANNEL_EMAIL,
            'recipient' => 'donor@example.test',
            'subject' => 'Donation confirmation',
            'message' => 'Synthetic donation message',
            'purpose' => CommunicationLog::PURPOSE_DONATION_CONFIRMATION,
            'status' => CommunicationLog::STATUS_QUEUED,
            'queued_at' => now(),
        ]);

        $job = new \App\Jobs\SendDonationConfirmationJob($log->id);

        $job->failed(new \RuntimeException(
            'SQLSTATE synthetic-donation-secret'
        ));

        $log->refresh();

        $this->assertSame(
            CommunicationLog::STATUS_FAILED,
            $log->status
        );

        $this->assertSame(
            'Donation confirmation delivery failed.',
            $log->error
        );

        $this->assertStringNotContainsString(
            'synthetic-donation-secret',
            $log->error
        );

        $this->assertNotNull($log->failed_at);
    }

    private function historicalErrorLog(): CommunicationLog
    {
        $organization = Organization::create([
            'name' => 'Historical communication security',
        ]);

        $event = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Historical communication event',
            'status' => Event::STATUS_ACTIVE,
        ]);

        return CommunicationLog::create([
            'event_id' => $event->id,
            'channel' => CommunicationLog::CHANNEL_EMAIL,
            'recipient' => 'participant@example.test',
            'subject' => 'Historical communication',
            'message' => 'Synthetic historical message',
            'purpose' => CommunicationLog::PURPOSE_BADGE_RESEND,
            'status' => CommunicationLog::STATUS_FAILED,
            'failed_at' => now(),
            'error' => 'SQLSTATE synthetic-historical-secret',
        ]);
    }

    public function test_communication_log_table_hides_historical_exception(): void
    {
        $log = $this->historicalErrorLog();

        $this->actingAs(
            \App\Models\User::factory()->create([
                'is_super_admin' => true,
                'is_gate_staff' => false,
            ])
        );

        \Livewire\Livewire::test(
            \App\Filament\Resources\CommunicationLogs\Pages\ListCommunicationLogs::class
        )
            ->assertCanSeeTableRecords([$log])
            ->assertDontSee('synthetic-historical-secret', false);

        $this->assertSame(
            'SQLSTATE synthetic-historical-secret',
            $log->fresh()->error
        );
    }

    public function test_communication_log_details_hide_historical_exception(): void
    {
        $log = $this->historicalErrorLog();

        $this->actingAs(
            \App\Models\User::factory()->create([
                'is_super_admin' => true,
                'is_gate_staff' => false,
            ])
        );

        \Livewire\Livewire::test(
            \App\Filament\Resources\CommunicationLogs\Pages\ViewCommunicationLog::class,
            ['record' => $log->getRouteKey()]
        )
            ->assertSee(
                \App\Support\CommunicationErrorPresenter::FALLBACK
            )
            ->assertDontSee('synthetic-historical-secret', false);

        $this->assertSame(
            'SQLSTATE synthetic-historical-secret',
            $log->fresh()->error
        );
    }

    public function test_historical_error_label_is_sanitized(): void
    {
        $log = $this->historicalErrorLog();

        $this->assertSame(
            \App\Support\CommunicationErrorPresenter::FALLBACK,
            $log->errorLabel()
        );

        $this->assertSame(
            'SQLSTATE synthetic-historical-secret',
            $log->fresh()->error
        );
    }

    public function test_error_modal_does_not_disclose_historical_exception(): void
    {
        $log = $this->historicalErrorLog();

        $this->actingAs(
            \App\Models\User::factory()->create([
                'is_super_admin' => true,
                'is_gate_staff' => false,
            ])
        );

        \Livewire\Livewire::test(
            \App\Filament\Resources\CommunicationLogs\Pages\ListCommunicationLogs::class
        )
            ->mountAction(
                \Filament\Actions\Testing\TestAction::make('view_error')
                    ->table($log)
            )
            ->assertSee(
                \App\Support\CommunicationErrorPresenter::FALLBACK
            )
            ->assertDontSee('synthetic-historical-secret', false);

        $this->assertSame(
            'SQLSTATE synthetic-historical-secret',
            $log->fresh()->error
        );
    }

}
