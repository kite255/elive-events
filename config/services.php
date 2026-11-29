<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file stores credentials and configuration for third-party services.
    | Keep secrets in .env and never hard-code API credentials here.
    |
    */


    /*
    |--------------------------------------------------------------------------
    | Postmark
    |--------------------------------------------------------------------------
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],


    /*
    |--------------------------------------------------------------------------
    | Resend
    |--------------------------------------------------------------------------
    */

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],


    /*
    |--------------------------------------------------------------------------
    | Amazon SES
    |--------------------------------------------------------------------------
    */

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),

        'secret' => env('AWS_SECRET_ACCESS_KEY'),

        'region' => env(
            'AWS_DEFAULT_REGION',
            'us-east-1'
        ),
    ],


    /*
    |--------------------------------------------------------------------------
    | Slack
    |--------------------------------------------------------------------------
    */

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env(
                'SLACK_BOT_USER_OAUTH_TOKEN'
            ),

            'channel' => env(
                'SLACK_BOT_USER_DEFAULT_CHANNEL'
            ),
        ],
    ],


    /*
    |--------------------------------------------------------------------------
    | Pesapal
    |--------------------------------------------------------------------------
    |
    | Pesapal API 3.0 configuration for online event payments.
    |
    | Supported environments:
    | - sandbox
    | - live
    |
    | Keep all credentials in .env / Coolify environment variables.
    |
    */

    /* Selcom hosted Checkout (disabled until merchant testing). */
    'selcom' => [
        'enabled' => (bool) env('SELCOM_ENABLED', false),
        'vendor_id' => env('SELCOM_VENDOR_ID'),
        'api_key' => env('SELCOM_API_KEY'),
        'api_secret' => env('SELCOM_API_SECRET'),
        'base_url' => env('SELCOM_BASE_URL'),
        'timeout' => (int) env('SELCOM_TIMEOUT', 30),
        'billing_address' => env('SELCOM_BILLING_ADDRESS', 'Tanzania'),
        'billing_city' => env('SELCOM_BILLING_CITY', 'Dar es Salaam'),
        'billing_region' => env('SELCOM_BILLING_REGION', 'Dar es Salaam'),
        'billing_postcode' => env('SELCOM_BILLING_POSTCODE', '00000'),
    ],


    'pesapal' => [

        // Disabled by default until live card checkout and ticket issuance are verified.
        'ticket_card_checkout_enabled' => (bool) env('PESAPAL_TICKET_CARD_CHECKOUT_ENABLED', false),

        /*
        |----------------------------------------------------------------------
        | Environment
        |----------------------------------------------------------------------
        */

        'environment' => env(
            'PESAPAL_ENVIRONMENT',
            'sandbox'
        ),

        /*
        |----------------------------------------------------------------------
        | API Base URL
        |----------------------------------------------------------------------
        |
        | You may override this value from .env if Pesapal changes an
        | endpoint or if a custom environment is required.
        |
        */

        'base_url' => env(
            'PESAPAL_BASE_URL'
        ),

        /*
        |----------------------------------------------------------------------
        | API Credentials
        |----------------------------------------------------------------------
        */

        'consumer_key' => env(
            'PESAPAL_CONSUMER_KEY'
        ),

        'consumer_secret' => env(
            'PESAPAL_CONSUMER_SECRET'
        ),

        /*
        |----------------------------------------------------------------------
        | Registered IPN ID
        |----------------------------------------------------------------------
        |
        | This value is returned by Pesapal after registering the public
        | eLive IPN URL. It is required before submitting payment orders.
        |
        */

        'ipn_id' => env(
            'PESAPAL_IPN_ID'
        ),

        /*
        |----------------------------------------------------------------------
        | Public URLs
        |----------------------------------------------------------------------
        |
        | These should normally use the production/staging public domain.
        | Do not use 127.0.0.1 for Pesapal IPN registration.
        |
        */

        'callback_url' => env(
            'PESAPAL_CALLBACK_URL'
        ),

        'ipn_url' => env(
            'PESAPAL_IPN_URL'
        ),

        /*
        |----------------------------------------------------------------------
        | IPN Notification Method
        |----------------------------------------------------------------------
        |
        | Pesapal API 3.0 accepts GET or POST when registering an IPN URL.
        |
        */

        'ipn_method' => env(
            'PESAPAL_IPN_METHOD',
            'POST'
        ),

        /*
        |----------------------------------------------------------------------
        | Billing Defaults
        |----------------------------------------------------------------------
        */

        'country_code' => env(
            'PESAPAL_COUNTRY_CODE',
            'TZ'
        ),

        /*
        |----------------------------------------------------------------------
        | Request Settings
        |----------------------------------------------------------------------
        */

        'timeout' => (int) env(
            'PESAPAL_TIMEOUT',
            30
        ),

    ],


    /*
    |--------------------------------------------------------------------------
    | SMS
    |--------------------------------------------------------------------------
    |
    | Generic SMS configuration used by eLive Events.
    |
    */

    'sms' => [
        'driver' => env(
            'SMS_DRIVER',
            'http'
        ),

        'provider' => env(
            'SMS_PROVIDER',
            'elive_sms'
        ),

        'api_url' => env(
            'SMS_API_URL'
        ),

        'api_key' => env(
            'SMS_API_KEY'
        ),

        'api_secret' => env(
            'SMS_API_SECRET'
        ),

        'sender_id' => env(
            'SMS_SENDER_ID',
            'eLive'
        ),

        'timeout' => (int) env(
            'SMS_TIMEOUT',
            30
        ),
    ],


    /*
    |--------------------------------------------------------------------------
    | eLive SMS Provider
    |--------------------------------------------------------------------------
    */

    'elive_sms' => [
        'certificate_sync_enabled' => env('CERTIFICATE_SMS_SYNC_ENABLED', false),
        'base_url' => env(
            'ELIVE_SMS_BASE_URL'
        ),

        'api_key' => env(
            'ELIVE_SMS_API_KEY'
        ),

        'api_secret' => env(
            'ELIVE_SMS_API_SECRET'
        ),

        'delivery_report_path' => env(
            'ELIVE_SMS_DELIVERY_REPORT_PATH'
        ),

        'balance_path' => env(
            'ELIVE_SMS_BALANCE_PATH'
        ),

        'timeout' => (int) env(
            'ELIVE_SMS_TIMEOUT',
            30
        ),
    ],


    /*
    |--------------------------------------------------------------------------
    | SMS Balance API
    |--------------------------------------------------------------------------
    */

    'sms_balance' => [
        'url' => env(
            'SMS_BALANCE_URL'
        ),

        'method' => env(
            'SMS_BALANCE_METHOD',
            'get'
        ),

        'api_key' => env(
            'SMS_BALANCE_API_KEY'
        ),

        'api_secret' => env(
            'SMS_BALANCE_API_SECRET'
        ),

        'timeout' => (int) env(
            'SMS_BALANCE_TIMEOUT',
            30
        ),
    ],


    /*
    |--------------------------------------------------------------------------
    | WhatsApp Cloud API
    |--------------------------------------------------------------------------
    |
    | Current WhatsApp use:
    |
    | - Automatic registration confirmation
    | - Digital badge delivery
    | - Ticket access delivery
    |
    */

    'whatsapp' => [

        /*
        |----------------------------------------------------------------------
        | Provider
        |----------------------------------------------------------------------
        */

        'provider' => env(
            'WHATSAPP_PROVIDER',
            'meta'
        ),


        /*
        |----------------------------------------------------------------------
        | Meta Graph API
        |----------------------------------------------------------------------
        */

        'graph_version' => env(
            'WHATSAPP_GRAPH_VERSION',
            'v24.0'
        ),


        /*
        |----------------------------------------------------------------------
        | Meta Credentials
        |----------------------------------------------------------------------
        */

        'access_token' => env(
            'WHATSAPP_ACCESS_TOKEN'
        ),

        'phone_number_id' => env(
            'WHATSAPP_PHONE_NUMBER_ID'
        ),

        'business_id' => env(
            'WHATSAPP_BUSINESS_ID'
        ),

        'app_id' => env(
            'WHATSAPP_APP_ID'
        ),

        'app_secret' => env(
            'WHATSAPP_APP_SECRET'
        ),


        /*
        |----------------------------------------------------------------------
        | Webhook
        |----------------------------------------------------------------------
        */

        'verify_token' => env(
            'WHATSAPP_VERIFY_TOKEN'
        ),


        /*
        |----------------------------------------------------------------------
        | Request Settings
        |----------------------------------------------------------------------
        */

        'timeout' => (int) env(
            'WHATSAPP_TIMEOUT',
            30
        ),


        /*
        |----------------------------------------------------------------------
        | Default Language
        |----------------------------------------------------------------------
        */

        'default_language' => env(
            'WHATSAPP_DEFAULT_LANGUAGE',
            'en'
        ),


        /*
        |----------------------------------------------------------------------
        | WhatsApp Templates
        |----------------------------------------------------------------------
        |
        | Environment variables provide deploy-specific defaults. Event-level
        | template selection can override these defaults when configured.
        |
        */

        'templates' => [

            'registration_confirmation' => env(
                'WHATSAPP_TEMPLATE_REGISTRATION_CONFIRMATION',
                'event_registration_confirmation'
            ),

            'ticket_access' => env(
                'WHATSAPP_TEMPLATE_TICKET_ACCESS',
                'concert_ticket_order_delivery_en'
            ),

        ],

    ],

];
