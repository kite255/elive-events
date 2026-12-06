\set ON_ERROR_STOP on
\timing on

BEGIN;

SET LOCAL statement_timeout = '60s';
SET LOCAL lock_timeout = '5s';

DO $guard$
BEGIN
    IF current_database() <> 'elive_events_performance_test'
        OR current_user <> 'elive_test'
    THEN
        RAISE EXCEPTION 'Unsafe benchmark database.';
    END IF;
END
$guard$;

SELECT MIN(event_id) AS benchmark_event
FROM attendees
\gset

\echo === BASELINE ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM attendees
WHERE event_id = :benchmark_event
AND status = 'registered'
ORDER BY created_at DESC, id DESC
LIMIT 50;

CREATE INDEX perf_attendees_event_created_id_idx
ON attendees (event_id, created_at, id);

\echo === ONE ADDITIONAL INDEX: DEFAULT LISTING ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM attendees
WHERE event_id = :benchmark_event
ORDER BY created_at DESC, id DESC
LIMIT 50;

\echo === ONE ADDITIONAL INDEX: STATUS FILTERING ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM attendees
WHERE event_id = :benchmark_event
AND status = 'registered'
ORDER BY created_at DESC, id DESC
LIMIT 50;

CREATE INDEX perf_attendees_event_status_created_id_idx
ON attendees (event_id, status, created_at, id);

\echo === TWO ADDITIONAL INDEXES: STATUS FILTERING ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM attendees
WHERE event_id = :benchmark_event
AND status = 'registered'
ORDER BY created_at DESC, id DESC
LIMIT 50;

\echo === RARE STATUS FILTER ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM attendees
WHERE event_id = :benchmark_event
AND status = 'pending_approval'
ORDER BY created_at DESC, id DESC
LIMIT 50;

ROLLBACK;
