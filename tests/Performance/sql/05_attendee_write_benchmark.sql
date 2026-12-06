\set ON_ERROR_STOP on
\timing on

BEGIN;

SET LOCAL statement_timeout = '120s';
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

-- Prepare identical disposable test tables.

CREATE TEMP TABLE perf_write_baseline
(LIKE attendees INCLUDING ALL);

CREATE TEMP TABLE perf_write_optimized
(LIKE attendees INCLUDING ALL);

-- Remove copied experimental indexes from both tables.
-- Existing application indexes remain intact.

DO $indexes$
DECLARE
    item record;
BEGIN
    FOR item IN
        SELECT
            c.relname AS index_name
        FROM pg_index i
        JOIN pg_class c ON c.oid = i.indexrelid
        WHERE i.indrelid IN (
            'perf_write_baseline'::regclass,
            'perf_write_optimized'::regclass
        )
        AND pg_get_indexdef(i.indexrelid) ~
        '(event_id, id\)|event_id, status, id\)|event_id, category_id, id\)|event_id, created_at, id\)|event_id, status, created_at, id\)|gin_trgm_ops)'
    LOOP
        EXECUTE format(
            'DROP INDEX pg_temp.%I',
            item.index_name
        );
    END LOOP;
END
$indexes$;

CREATE INDEX ON perf_write_optimized
(event_id, created_at, id);

CREATE INDEX ON perf_write_optimized
(event_id, status, created_at, id);

CREATE INDEX ON perf_write_optimized
(event_id, category_id, id);

CREATE INDEX ON perf_write_optimized
USING gin (full_name gin_trgm_ops);

\echo === BASELINE: INSERT 60000 ATTENDEES ===

INSERT INTO perf_write_baseline
SELECT * FROM attendees;

\echo === OPTIMIZED: INSERT 60000 ATTENDEES ===

INSERT INTO perf_write_optimized
SELECT * FROM attendees;

\echo === BASELINE: CHECK-IN STATUS UPDATE ===

EXPLAIN (ANALYZE, BUFFERS)
UPDATE perf_write_baseline
SET status = 'checked_in',
    checked_in_at = NOW()
WHERE event_id = :benchmark_event
AND status = 'registered';

\echo === OPTIMIZED: CHECK-IN STATUS UPDATE ===

EXPLAIN (ANALYZE, BUFFERS)
UPDATE perf_write_optimized
SET status = 'checked_in',
    checked_in_at = NOW()
WHERE event_id = :benchmark_event
AND status = 'registered';

\echo === BASELINE: NAME UPDATE ===

EXPLAIN (ANALYZE, BUFFERS)
UPDATE perf_write_baseline
SET full_name = full_name || ' Updated'
WHERE event_id = :benchmark_event;

\echo === OPTIMIZED: NAME UPDATE ===

EXPLAIN (ANALYZE, BUFFERS)
UPDATE perf_write_optimized
SET full_name = full_name || ' Updated'
WHERE event_id = :benchmark_event;

\echo === INDEX STORAGE COMPARISON ===

SELECT
    relname,
    pg_size_pretty(pg_relation_size(oid)) AS table_size,
    pg_size_pretty(pg_indexes_size(oid)) AS indexes_size
FROM pg_class
WHERE relnamespace = pg_my_temp_schema()
AND relname IN (
    'perf_write_baseline',
    'perf_write_optimized'
);

ROLLBACK;
