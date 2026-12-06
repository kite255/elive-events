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
END
$guard$;

CREATE INDEX IF NOT EXISTS perf_attendees_event_id_idx
ON attendees (event_id, id);

CREATE INDEX IF NOT EXISTS perf_attendees_event_status_id_idx
ON attendees (event_id, status, id);

CREATE INDEX IF NOT EXISTS perf_attendees_event_category_id_idx
ON attendees (event_id, category_id, id);

CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE INDEX IF NOT EXISTS perf_attendees_name_trgm_idx
ON attendees USING gin (full_name gin_trgm_ops);

COMMIT;

ANALYZE attendees;

SELECT
    indexrelname AS index_name,
    pg_size_pretty(
        pg_relation_size(indexrelid)
    ) AS index_size
FROM pg_stat_user_indexes
WHERE indexrelname LIKE 'perf_attendees_%'
ORDER BY pg_relation_size(indexrelid) DESC;
