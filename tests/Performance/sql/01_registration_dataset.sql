\set ON_ERROR_STOP on
\timing on

BEGIN;

SET LOCAL statement_timeout = '5min';
SET LOCAL lock_timeout = '5s';

DO $guard$
BEGIN
    IF current_database() <> 'elive_events_performance_test'
        OR current_user <> 'elive_test'
    THEN
        RAISE EXCEPTION 'Unsafe benchmark database.';
    END IF;

    IF EXISTS (SELECT 1 FROM organizations)
        OR EXISTS (SELECT 1 FROM events)
        OR EXISTS (SELECT 1 FROM attendees)
    THEN
        RAISE EXCEPTION
            'Benchmark tables are not empty. Refusing duplicate seed.';
    END IF;
END
$guard$;

-- Ten fictional organizations.

INSERT INTO organizations (
    name,
    slug,
    status,
    sms_enabled,
    email_enabled,
    whatsapp_enabled,
    created_at,
    updated_at
)
SELECT
    'Performance Organization ' || n,
    'perf-org-' || n,
    'active',
    false,
    false,
    false,
    NOW(),
    NOW()
FROM generate_series(1, 10) AS g(n);

-- Ten registration events and ten ticketing events.

INSERT INTO events (
    organization_id,
    name,
    slug,
    event_code,
    status,
    capacity,
    starts_at,
    ends_at,
    registration_is_open,
    registration_auto_generate_badge,
    registration_sms_enabled,
    registration_email_enabled,
    registration_whatsapp_enabled,
    created_at,
    updated_at
)
SELECT
    o.id,
    CASE
        WHEN k = 1 THEN 'Performance Registration '
        ELSE 'Performance Ticketing '
    END || o.id,
    'perf-event-' || o.id || '-' || k,
    'PF' || LPAD(o.id::text, 3, '0') || k,
    'active',
    6000,
    NOW() + INTERVAL '7 days',
    NOW() + INTERVAL '8 days',
    false,
    false,
    false,
    false,
    false,
    NOW(),
    NOW()
FROM organizations o
CROSS JOIN generate_series(1, 2) AS g(k)
WHERE o.slug LIKE 'perf-org-%';

-- Three badge types per registration event.

INSERT INTO badge_types (
    event_id,
    name,
    width,
    height,
    is_default,
    is_active,
    created_at,
    updated_at
)
SELECT
    e.id,
    v.name,
    600,
    900,
    v.name = 'Delegate',
    true,
    NOW(),
    NOW()
FROM events e
CROSS JOIN (
    VALUES ('Delegate'), ('VIP'), ('Staff')
) AS v(name)
WHERE e.name LIKE 'Performance Registration %';

-- Matching attendee categories.

INSERT INTO attendee_categories (
    event_id,
    badge_type_id,
    name,
    is_public,
    is_active,
    sort_order,
    created_at,
    updated_at
)
SELECT
    b.event_id,
    b.id,
    b.name,
    true,
    true,
    CASE b.name
        WHEN 'Delegate' THEN 1
        WHEN 'VIP' THEN 2
        ELSE 3
    END,
    NOW(),
    NOW()
FROM badge_types b
JOIN events e ON e.id = b.event_id
WHERE e.name LIKE 'Performance Registration %';

-- Six thousand attendees per registration event.
-- All identities are synthetic. Phone numbers remain NULL.

INSERT INTO attendees (
    event_id,
    category_id,
    badge_type_id,
    full_name,
    email,
    organization_name,
    position,
    status,
    registration_source,
    registered_at,
    badge_number,
    public_token,
    event_sequence,
    badge_status,
    checked_in_at,
    created_at,
    updated_at
)
SELECT
    e.id,
    c.id,
    c.badge_type_id,
    'Synthetic Attendee ' || e.id || '-' || n,
    'perf-' || e.id || '-' || n || '@example.invalid',
    'Synthetic Company ' || (n % 100 + 1),
    CASE n % 4
        WHEN 0 THEN 'Engineer'
        WHEN 1 THEN 'Manager'
        WHEN 2 THEN 'Officer'
        ELSE 'Participant'
    END,
    CASE
        WHEN n % 2 = 0 THEN 'checked_in'
        ELSE 'registered'
    END,
    'manual',
    NOW() - (n % 90) * INTERVAL '1 day',
    'PERF-' || e.id || '-' || LPAD(n::text, 6, '0'),
    MD5('attendee-' || e.id || '-' || n),
    n,
    'pending',
    CASE
        WHEN n % 2 = 0 THEN NOW()
        ELSE NULL
    END,
    NOW() - (n % 90) * INTERVAL '1 day',
    NOW()
FROM events e
CROSS JOIN generate_series(1, 6000) AS g(n)
JOIN attendee_categories c
    ON c.event_id = e.id
    AND c.name = CASE
        WHEN n % 10 = 0 THEN 'VIP'
        WHEN n % 10 = 1 THEN 'Staff'
        ELSE 'Delegate'
    END
WHERE e.name LIKE 'Performance Registration %';

-- Generate one history record for each checked-in attendee.

INSERT INTO check_ins (
    event_id,
    attendee_id,
    method,
    checked_in_at,
    device_name,
    created_at,
    updated_at
)
SELECT
    event_id,
    id,
    'qr',
    checked_in_at,
    'Synthetic Scanner',
    checked_in_at,
    checked_in_at
FROM attendees
WHERE status = 'checked_in';

COMMIT;

ANALYZE organizations;
ANALYZE events;
ANALYZE badge_types;
ANALYZE attendee_categories;
ANALYZE attendees;
ANALYZE check_ins;
