<?php

namespace Tests\Feature\Badges;

use App\Filament\Resources\Attendees\AttendeeResource;
use App\Filament\Resources\Attendees\Pages\ListAttendees;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Services\BadgeGenerationService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class BadgeActionAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function participant(string $role): array
    {
        Queue::fake();

        $organization = Organization::create([
            'name' => 'Badge action security',
        ]);

        $event = Event::create([
            'organization_id' => $organization->id,
            'name' => 'Badge action security event',
            'status' => Event::STATUS_ACTIVE,
        ]);

        $user = User::factory()->create([
            'is_super_admin' => false,
            'is_gate_staff' => false,
        ]);

        $organization->users()->attach($user->id, [
            'role' => $role,
            'status' => User::ORGANIZATION_STATUS_ACTIVE,
            'is_owner' => false,
            'joined_at' => now(),
        ]);

        $event->assignUser($user, $role);

        $attendee = Attendee::create([
            'event_id' => $event->id,
            'full_name' => 'Security test attendee',
            'email' => 'participant@example.test',
            'registration_source' => 'manual',
            'status' => 'registered',
        ]);

        return [$user, $event, $attendee];
    }

    public function test_report_viewer_cannot_generate_badge(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_REPORT_VIEWER
        );

        $this->actingAs($user);

        $this->assertTrue(
            AttendeeResource::getEloquentQuery()
                ->whereKey($attendee->id)
                ->exists()
        );

        $this->assertFalse(
            AttendeeResource::canManageBadge($attendee)
        );

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        Livewire::test(ListAttendees::class)
            ->callAction(
                TestAction::make('generate_badge')
                    ->table($attendee)
            )
            ->assertForbidden();

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_badge_permission_is_rechecked_after_mount(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        $this->assertTrue(
            AttendeeResource::canManageBadge($attendee)
        );

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        $page = Livewire::test(ListAttendees::class)
            ->mountAction(
                TestAction::make('generate_badge')
                    ->table($attendee)
            );

        $event->suspendAssignedUser($user);

        $page->call('callMountedAction')
            ->assertForbidden();

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_unexpected_resend_exception_is_not_disclosed(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        $delivery = $this->mock(
            \App\Services\BadgeDeliveryService::class
        );

        $delivery->shouldReceive('availableChannels')
            ->andReturn(['email' => 'Email']);

        $delivery->shouldReceive('resend')
            ->once()
            ->andThrow(new \RuntimeException(
                'Internal SQL connection failure: synthetic-secret'
            ));

        Livewire::test(ListAttendees::class)
            ->callAction(
                TestAction::make('resend_badge')
                    ->table($attendee),
                data: ['channel' => 'email']
            )
            ->assertActionHalted(
                TestAction::make('resend_badge')->table($attendee)
            )
            ->assertActionDataSet(['channel' => 'email'])
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('Badge resend failed')
                    ->body('Unable to queue badge delivery. Please try again or contact your administrator.')
                    ->danger()
            );

        Queue::assertNothingPushed();
    }

    public function test_expected_resend_error_remains_actionable(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        $delivery = $this->mock(
            \App\Services\BadgeDeliveryService::class
        );

        $delivery->shouldReceive('availableChannels')
            ->andReturn(['email' => 'Email']);

        $delivery->shouldReceive('resend')
            ->once()
            ->andThrow(
                new \App\Exceptions\BadgeDeliveryException(
                    'Registration payment must be completed before badge delivery.'
                )
            );

        Livewire::test(ListAttendees::class)
            ->callAction(
                TestAction::make('resend_badge')
                    ->table($attendee),
                data: ['channel' => 'email']
            )
            ->assertActionHalted(
                TestAction::make('resend_badge')->table($attendee)
            )
            ->assertActionDataSet(['channel' => 'email'])
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('Badge resend failed')
                    ->body('Registration payment must be completed before badge delivery.')
                    ->danger()
            );

        Queue::assertNothingPushed();
    }

    public function test_ineligible_registration_does_not_change_badge_status(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        $attendee->forceFill([
            'status' => 'pending_approval',
        ])->save();

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        Livewire::test(ListAttendees::class)
            ->assertActionHidden(
                TestAction::make('generate_badge')
                    ->table($attendee)
            );

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_report_viewer_cannot_bulk_generate_badges(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_REPORT_VIEWER
        );

        $this->actingAs($user);

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        Livewire::test(ListAttendees::class)
            ->selectTableRecords([$attendee])
            ->callAction(
                TestAction::make('generate_badges')
                    ->table()
                    ->bulk()
            )
            ->assertForbidden();

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_bulk_generation_permission_is_rechecked_after_mount(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        $page = Livewire::test(ListAttendees::class)
            ->selectTableRecords([$attendee])
            ->mountAction(
                TestAction::make('generate_badges')
                    ->table()
                    ->bulk()
            );

        $event->suspendAssignedUser($user);

        $page->call('callMountedAction')
            ->assertForbidden();

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_bulk_generation_skips_ineligible_registration(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        $attendee->forceFill([
            'status' => 'pending_approval',
        ])->save();

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        Livewire::test(ListAttendees::class)
            ->selectTableRecords([$attendee])
            ->callAction(
                TestAction::make('generate_badges')
                    ->table()
                    ->bulk()
            )
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('Badge generation completed')
                    ->body('Generated: 0. Failed: 0. Skipped: 1.')
                    ->warning()
            );

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_bulk_mark_printed_does_not_report_success_for_missing_badge(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        \Illuminate\Support\Facades\Storage::fake('badges');
        \Illuminate\Support\Facades\Storage::fake('public');

        $attendee->forceFill([
            'badge_path' => null,
        ])->save();

        $before = $attendee->fresh()->badge_status;

        Livewire::test(ListAttendees::class)
            ->selectTableRecords([$attendee])
            ->callAction(
                TestAction::make('mark_badges_printed')
                    ->table()
                    ->bulk()
            )
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('No badges marked as printed')
                    ->body('Updated: 0. Skipped: 1.')
                    ->warning()
            );

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        $this->assertNull(
            $attendee->fresh()->badge_printed_at
        );
    }

    public function test_report_viewer_cannot_bulk_mark_badges_printed(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_REPORT_VIEWER
        );

        $this->actingAs($user);

        $before = $attendee->fresh()->badge_status;

        Livewire::test(ListAttendees::class)
            ->selectTableRecords([$attendee])
            ->callAction(
                TestAction::make('mark_badges_printed')
                    ->table()
                    ->bulk()
            )
            ->assertForbidden();

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );
    }

    public function test_bulk_generation_rechecks_registration_status_after_mount(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $this->actingAs($user);

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        $page = Livewire::test(ListAttendees::class)
            ->selectTableRecords([$attendee])
            ->mountAction(
                TestAction::make('generate_badges')
                    ->table()
                    ->bulk()
            );

        $attendee->forceFill([
            'status' => 'pending_approval',
        ])->save();

        $page->call('callMountedAction')
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('Badge generation completed')
                    ->body('Generated: 0. Failed: 0. Skipped: 1.')
                    ->warning()
            );

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_unpaid_registration_cannot_generate_badge_or_change_badge_status(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        config(['registration.category_pricing_enabled' => true]);

        $event->update([
            'event_type' => 'conference',
        ]);

        $event->paymentSetting()->updateOrCreate([], [
            'payments_enabled' => true,
            'registration_fee' => '50000.00',
            'registration_pricing_mode' => 'fixed',
            'currency' => 'TZS',
            'block_check_in_if_unpaid' => true,
        ]);

        $attendee->forceFill([
            'registration_source' => 'public',
            'registration_fee_snapshot' => '50000.00',
            'registration_currency_snapshot' => 'TZS',
            'registration_price_locked_at' => now(),
            'status' => 'registered',
        ])->save();

        $this->actingAs($user);

        $this->assertFalse(
            app(\App\Services\RegistrationCommunicationEligibility::class)
                ->allows($attendee->fresh())
        );

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        Livewire::test(ListAttendees::class)
            ->callAction(
                TestAction::make('generate_badge')
                    ->table($attendee)
            )
            ->assertNotified(
                \Filament\Notifications\Notification::make()
                    ->title('Badge generation unavailable')
                    ->body('Registration must be approved and required payment completed before badge generation.')
                    ->warning()
            );

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }

    public function test_workspace_attendee_manager_rejects_foreign_event(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_EVENT_MANAGER
        );

        $event->update(['event_type' => 'conference']);

        $foreign = Organization::create([
            'name' => 'Restricted workspace organization',
        ]);

        $foreignEvent = Event::create([
            'organization_id' => $foreign->id,
            'name' => 'Restricted workspace event',
            'event_type' => 'conference',
            'status' => Event::STATUS_ACTIVE,
        ]);

        $this->actingAs($user);

        $manager = \App\Filament\Resources\Events\RelationManagers\AttendeesRelationManager::class;
        $page = \App\Filament\Resources\Events\Pages\EditEvent::class;

        $this->assertTrue(
            $manager::canViewForRecord($event->fresh(), $page)
        );

        $this->assertFalse(
            $manager::canViewForRecord($foreignEvent, $page)
        );

        $event->suspendAssignedUser($user);

        $this->assertFalse(
            $manager::canViewForRecord($event->fresh(), $page)
        );
    }

    public function test_workspace_report_viewer_cannot_bulk_generate_badges(): void
    {
        [$user, $event, $attendee] = $this->participant(
            User::ORGANIZATION_ROLE_REPORT_VIEWER
        );

        $event->update(['event_type' => 'conference']);

        $this->actingAs($user);

        $before = $attendee->fresh()->badge_status;

        $this->mock(BadgeGenerationService::class)
            ->shouldNotReceive('generateForAttendee');

        Livewire::test(
            \App\Filament\Resources\Events\RelationManagers\AttendeesRelationManager::class,
            [
                'ownerRecord' => $event->fresh(),
                'pageClass' => \App\Filament\Resources\Events\Pages\EditEvent::class,
            ]
        )
            ->selectTableRecords([$attendee])
            ->callAction(
                TestAction::make('generate_badges')
                    ->table()
                    ->bulk()
            )
            ->assertForbidden();

        $this->assertSame(
            $before,
            $attendee->fresh()->badge_status
        );

        Queue::assertNothingPushed();
    }
}
