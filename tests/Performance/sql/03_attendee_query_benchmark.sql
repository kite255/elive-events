\set ON_ERROR_STOP on
\timing on

SELECT MIN(event_id) AS benchmark_event
FROM attendees
\gset

\echo === ATTENDEE LISTING ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM attendees
WHERE event_id = :benchmark_event
ORDER BY id DESC
LIMIT 50;

\echo === STATUS FILTERING ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM attendees
WHERE event_id = :benchmark_event
AND status = 'registered'
ORDER BY id DESC
LIMIT 50;

\echo === ATTENDEE NAME SEARCH ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT id, full_name, email, status
FROM attendees
WHERE event_id = :benchmark_event
AND full_name ILIKE '%Attendee%123%'
ORDER BY full_name
LIMIT 50;

\echo === ATTENDANCE SUMMARY ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT status, COUNT(*)
FROM attendees
WHERE event_id = :benchmark_event
GROUP BY status;

\echo === CHECK-IN HISTORY ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT *
FROM check_ins
WHERE event_id = :benchmark_event
ORDER BY checked_in_at DESC
LIMIT 50;

\echo === CATEGORY SUMMARY ===

EXPLAIN (ANALYZE, BUFFERS)
SELECT c.name, COUNT(a.id)
FROM attendee_categories c
LEFT JOIN attendees a
    ON a.category_id = c.id
    AND a.event_id = c.event_id
WHERE c.event_id = :benchmark_event
GROUP BY c.id, c.name;
