<?php

namespace Tests\Feature\Communications;

use App\Support\CommunicationErrorPresenter;
use Tests\TestCase;

class CommunicationErrorPresenterTest extends TestCase
{
    public function test_internal_exception_details_are_hidden(): void
    {
        foreach ([
            'SQLSTATE synthetic-database-error',
            'Connection failed: password=synthetic-secret',
            'Bearer synthetic-access-token',
            '/var/www/html/internal/file.php:42',
            '<script>synthetic-error</script>',
        ] as $error) {
            $this->assertSame(
                CommunicationErrorPresenter::FALLBACK,
                CommunicationErrorPresenter::present($error)
            );
        }
    }

    public function test_uncertain_delivery_remains_actionable(): void
    {
        $message = 'Delivery outcome uncertain; reconcile before retrying.';

        $this->assertSame(
            $message,
            CommunicationErrorPresenter::present($message)
        );
    }

    public function test_business_errors_are_preserved(): void
    {
        foreach ([
            'Campaign or recipient is no longer eligible for delivery.',
            'Missing or invalid email address.',
            'Missing or invalid mobile number.',
            'Missing or invalid WhatsApp mobile number.',
            'Missing or invalid recipient.',
            'Registration is no longer eligible for confirmation or badge delivery.',
            'Badge unavailable or recipient contact changed before delivery.',
            'Donation confirmation delivery failed.',
            'Unable to queue automatic communication. Contact your administrator.',
        ] as $message) {
            $this->assertSame(
                $message,
                CommunicationErrorPresenter::present($message)
            );
        }
    }

    public function test_empty_error_remains_empty(): void
    {
        foreach ([null, '', '   '] as $error) {
            $this->assertNull(
                CommunicationErrorPresenter::present($error)
            );
        }
    }

    public function test_safe_message_with_appended_secret_is_rejected(): void
    {
        $this->assertSame(
            CommunicationErrorPresenter::FALLBACK,
            CommunicationErrorPresenter::present(
                'Delivery outcome uncertain; reconcile before retrying.'
                .' synthetic-secret'
            )
        );
    }
}
