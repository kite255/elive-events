# Initial repository inventory
Source: complete recursive tree at baseline 86185e6; selected files reviewed in prior staging inspection. File presence is not proof of runtime correctness.
| Area | Existing evidence | Next audit |
|---|---|---|
| Event/admission | EventResource, EventAdmissionConfiguration, EventPresetService, EventPublicationReadiness | Wizard persistence, feature visibility, event lifecycle |
| Registration | RegistrationStatusService, RegistrationPaymentFollowUp, registration tests | Cancellation, approval/payment follow-up, capacity |
| Tickets | TicketOrderService, TicketIssuanceService, TicketAvailabilityService, TicketUpgradeService, rendering services | Concurrent purchase, recovery, cancellation/refund |
| Badges | BadgeGenerationService, BadgeDeliveryService, BadgeTemplate, BadgePrintStation | Eligibility, template and printing workflow |
| Attendance | CheckInService, TicketCheckInService, CheckInStation, GateCheckIn, TicketScanner, ManualCheckIn | Permissions and safe consolidation |
| Programme | EventDay, EventSession | Session capacity and attendance |
| Communications | CommunicationCenter, CommunicationCampaignResource, AutomaticCommunicationService, SmsService, WhatsAppService | Queues, delivery and retry idempotency |
| Merchandise | MerchandiseOrder, MerchandiseProduct, MerchandiseVariant | Inventory and fulfillment |
| Donations | DonationCampaign, DonationPaymentService, ManualDonationService | Reconciliation |
| Payments/finance | SelcomService, PesapalService, PaymentReconciliationService, EventFinanceClearanceService, EventPayoutService | Webhooks, ledger, settlements, historical fees |
| Organizations | Organization, OrganizerManagementService | Isolation, roles and onboarding |
| Reports | AttendanceReport, AttendeeReport, EventFinanceReport, DonationReports, BadgePrintReport | Consolidation |
| Certificates | No dedicated named files found in baseline tree | Confirm source absence; proposed module |
| Photo Frames | No dedicated named files found in baseline tree | Confirm source absence; proposed module |
| Monitoring | config/backup.php, Docker configuration, finance-validation CI | Live health, recovery and CI scope |
Counts: 29 Filament page files, 27 resource classes, 52 model files, 70 service files, 135 migration files, 194 test directory files, 8 job files, 2 policy files. No files under resources/views/components/ at baseline; reusable patterns may exist elsewhere.

## Participant Photo — feature branch checkpoint
| Feature | Implementation and status |
|---|---|
| Optional attendee photo | Private storage, authorized upload/replace/remove/preview; service security tests passed at 26cb11a; actual UI acceptance pending |
| Badge photo element | Optional custom-mode configuration, shape, fitting, border, missing-photo behavior, drag and resize; photo-specific browser extension at 2135022 pending result |
| Badge outputs | Shared GD photo tile in SVG/PNG, PDF from PNG; regression passed at 58884c1 and 26cb11a; visual and physical acceptance pending |
| Security | Scoped paths, bounded uploads, JPEG re-encoding, private badge generation prerequisite; staging configuration/delivery validation pending |

### Participant Photo acceptance follow-up
At b5355ed, browser run 46501847731 verified authenticated upload, preview, replacement and removal across reloads; photo canvas interactions and mobile/desktop in both themes passed. Actual private SVG/PNG/PDF output and automated QR decoding previously passed. Platform run 46501847788 passed 989 tests with 7 skipped. Physical printing, real-device scan, private delivery/worker runtime and integrated staging acceptance remain pending.

## 2026-12-01 branch audit at `174c3e8`

| Master plan phase | Source evidence and outstanding work |
|---|---|
| 1–2 | Inventory, scoped access tests, reconciliation commands and backup configuration exist. Full access audit, staging queue/scheduler checks and backup restoration remain open. |
| 3 | `config/brand.php` and `AdminPanelProvider` already define and consume Filament branding. Platform logo propagation to Blade views is the next increment. Runtime palette and accessibility review remain open. |
| 4 | `EventAdmissionConfiguration`, `EventPublicationReadiness`, `EventWorkspace` and `EventWorkspaceNavigation` implement admission configuration, workspace and contextual links. Module-level workspace acceptance remains open. |
| 5 | Registration, ticketing, attendance, programme and communications have existing entry points. PR #218 integrated the Badge Designer, Custom Text and Participant Photo. Physical printing and real-device QR scanning are deferred. |
| 6 | `EventFinanceReconciliationService`, `PaymentReconciliationService` and `EventPayoutService` implement reconciliation and manual settlements. Refund coverage and staging acceptance need separate review. |
| 7 | Certificates already have settings, templates, issuance, revocation, verification, delivery and reports. The application tree has no dedicated Photo Frames module. Shared template primitives require review before extending this phase. |
| 8–9 | Event performance, sales and attendance reports already exist. Organizer/public experience, integrated visual review and release acceptance remain open. |

## 2026-12-04 — Sidebar navigation increment
| Feature | Status |
|---|---|
| Nested route active state | Implemented in EventWorkspaceNavigation; parent links and existing group expansion retained |
| Attendee QR workspace | Context carried from attendee table, validated at page mount, permission-aware return link; implemented |
| Event isolation | Existing scoped resource queries and permissions reused; missing and mismatched record context regression passed at 1855aff |
| Acceptance | Platform run 47205229580 passed 1004 tests, 7 skipped; direct QR page and read-only return tests added subsequently, combined CI pending at this checkpoint; browser/staging acceptance pending |
