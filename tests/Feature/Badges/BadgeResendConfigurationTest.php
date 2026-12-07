<?php

namespace Tests\Feature\Badges;

use App\Models\CommunicationLog;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Jobs\SendAutomaticCommunicationJob;
use App\Services\BadgeGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use App\Services\BadgeDeliveryService;
use Tests\TestCase;

class BadgeResendConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_badge_resend_service_and_purpose_are_registered(): void
    {
        $this->assertTrue(
            class_exists(
                BadgeDeliveryService::class
            )
        );

        $this->assertSame(
            'badge_resend',
            CommunicationLog::PURPOSE_BADGE_RESEND
        );
    }

    public function test_event_attendee_table_exposes_badge_resend_actions(): void
    {
        $relationManager = file_get_contents(
            app_path(
                'Filament/Resources/Events/RelationManagers/AttendeesRelationManager.php'
            )
        );

        $this->assertIsString(
            $relationManager
        );

        $this->assertStringContainsString(
            "Action::make('resend_badge')",
            $relationManager
        );

        $this->assertStringContainsString(
            "BulkAction::make('resend_badges')",
            $relationManager
        );

        $this->assertStringContainsString(
            'BadgeDeliveryService::class',
            $relationManager
        );
    }

    public function test_global_attendee_table_exposes_badge_resend_action(): void
    {
        $attendeesTable = file_get_contents(
            app_path(
                'Filament/Resources/Attendees/Tables/AttendeesTable.php'
            )
        );

        $this->assertIsString(
            $attendeesTable
        );

        $this->assertStringContainsString(
            "Action::make('resend_badge')",
            $attendeesTable
        );

        $this->assertStringContainsString(
            'BadgeDeliveryService::class',
            $attendeesTable
        );
    }

    private function attendeeWithBadgePath(): Attendee
    {
        Storage::fake('public');
        Storage::fake('badges');
        Queue::fake();
        $org = Organization::create(['name' => 'Badge recovery organization']);
        $event = Event::create(['organization_id' => $org->id, 'name' => 'Badge recovery event', 'status' => Event::STATUS_ACTIVE]);

        $attendee = Attendee::create([
            'event_id' => $event->id,
            'full_name' => 'Badge participant',
            'email' => 'participant@example.test',
            'status' => 'registered',
        ]);
        $attendee->forceFill(['badge_path' => 'events/'.$event->id.'/badges/png/attendee-'.$attendee->id.'-participant.png'])->save();

        return $attendee;
    }

    public function test_resend_service_reuses_existing_badge_before_generating(): void
    {
        $attendee = $this->attendeeWithBadgePath();
        Storage::disk('public')->put($attendee->badge_path, 'existing badge');
        $renderer = \Mockery::mock(BadgeGenerationService::class);
        $renderer->shouldNotReceive('generateForAttendee');
        $this->app->instance(BadgeGenerationService::class, $renderer);

        $log = app(BadgeDeliveryService::class)->resend($attendee, CommunicationLog::CHANNEL_EMAIL);

        $this->assertSame(CommunicationLog::PURPOSE_BADGE_RESEND, $log->purpose);
        $this->assertSame(CommunicationLog::STATUS_QUEUED, $log->status);
        Queue::assertPushed(SendAutomaticCommunicationJob::class, 1);
    }

    public function test_resend_recovers_missing_badge_file(): void
    {
        $attendee = $this->attendeeWithBadgePath();
        $renderer = \Mockery::mock(BadgeGenerationService::class);
        $renderer->shouldReceive('generateForAttendee')->once()->andReturnUsing(function (Attendee $record) use ($attendee): string {
            $this->assertSame($attendee->id, $record->id);
            Storage::disk('public')->put($record->badge_path, 'recovered badge');

            return $record->badge_path;
        });
        $this->app->instance(BadgeGenerationService::class, $renderer);

        $log = app(BadgeDeliveryService::class)->resend($attendee, CommunicationLog::CHANNEL_EMAIL);

        Storage::disk('public')->assertExists($attendee->badge_path);
        $this->assertSame(CommunicationLog::STATUS_QUEUED, $log->status);
        Queue::assertPushed(SendAutomaticCommunicationJob::class, 1);
    }

    public function test_resend_does_not_queue_when_badge_recovery_produces_no_file(): void
    {
        $attendee = $this->attendeeWithBadgePath();
        $renderer = \Mockery::mock(BadgeGenerationService::class);
        $renderer->shouldReceive('generateForAttendee')->once()->andReturn($attendee->badge_path);
        $this->app->instance(BadgeGenerationService::class, $renderer);

        try {
            app(BadgeDeliveryService::class)->resend($attendee, CommunicationLog::CHANNEL_EMAIL);
            $this->fail('Missing badge file should prevent delivery.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The attendee badge could not be generated.', $exception->getMessage());
        }

        $this->assertFalse(CommunicationLog::where('attendee_id', $attendee->id)->exists());
        Queue::assertNothingPushed();
    }

    public function test_unsupported_channel_is_a_safe_business_exception(): void
    {
        $attendee = $this->attendeeWithBadgePath();

        $this->expectException(
            \App\Exceptions\BadgeDeliveryException::class
        );

        $this->expectExceptionMessage(
            'Unsupported badge delivery channel.'
        );

        app(BadgeDeliveryService::class)->resend(
            $attendee,
            'invalid-channel'
        );
    }

    public function test_duplicate_resend_uses_dedicated_conflict_exception(): void
    {
        $attendee = $this->attendeeWithBadgePath();

        Storage::disk('public')->put(
            $attendee->badge_path,
            'existing badge'
        );

        $renderer = \Mockery::mock(BadgeGenerationService::class);
        $renderer->shouldNotReceive('generateForAttendee');

        $this->app->instance(
            BadgeGenerationService::class,
            $renderer
        );

        $delivery = app(BadgeDeliveryService::class);

        $delivery->resend(
            $attendee,
            CommunicationLog::CHANNEL_EMAIL
        );

        try {
            $delivery->resend(
                $attendee,
                CommunicationLog::CHANNEL_EMAIL
            );

            $this->fail('Duplicate badge resend was accepted.');
        } catch (\App\Exceptions\BadgeResendConflictException $exception) {
            $this->assertInstanceOf(
                \DomainException::class,
                $exception
            );
        }

        Queue::assertPushed(
            SendAutomaticCommunicationJob::class,
            1
        );

        $this->assertSame(
            1,
            CommunicationLog::query()
                ->where('attendee_id', $attendee->id)
                ->where('purpose', CommunicationLog::PURPOSE_BADGE_RESEND)
                ->count()
        );
    }

    public function test_unapproved_attendee_cannot_queue_badge_delivery(): void
    {
        $attendee = $this->attendeeWithBadgePath();

        $attendee->forceFill([
            'status' => 'pending_approval',
        ])->save();

        try {
            app(BadgeDeliveryService::class)->resend(
                $attendee,
                CommunicationLog::CHANNEL_EMAIL
            );

            $this->fail('Unapproved attendee badge was queued.');
        } catch (\App\Exceptions\BadgeDeliveryException $exception) {
            $this->assertSame(
                'Badges can only be sent to approved or registered attendees.',
                $exception->getMessage()
            );
        }

        Queue::assertNothingPushed();

        $this->assertFalse(
            CommunicationLog::query()
                ->where('attendee_id', $attendee->id)
                ->exists()
        );
    }
}
