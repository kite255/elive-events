# eLive Events — Performance Baseline

## 2026-12-07 — Attendee Database Optimization

### Environment

- PostgreSQL 16
- Isolated synthetic performance database
- 10 organizations
- 20 events
- 60,000 attendees
- 30,000 check-ins
- 6,000 attendees per registration event

### Selected index

attendees_event_created_id_idx
(event_id, created_at, id)

### Read benchmarks

| Query | Baseline median | Experimental median |
|---|---:|---:|
| Default listing | 16.570 ms | 0.178 ms |
| Status-filtered listing, one index | 17.481 ms | 0.325 ms |
| Deep pagination | 25.208 ms | 4.912 ms |

### Permanent index verification

- Default listing: 0.779 ms
- Status-filtered listing: 0.361 ms
- PostgreSQL selected the permanent index.
- Migration rollback: 35.20 ms
- Migration reapplication: 258.22 ms
- Attendee and check-in counts preserved.

### Write overhead

Single-index temporary-table benchmark:

- Insert 60,000 attendees: median 1.772 seconds.
- Update 3,000 statuses: median 135.952 milliseconds.
- Update 6,000 names: median 298.641 milliseconds.
- Index storage after workload: approximately 21 MB,
  compared with 18 MB without the additional index.

### Engineering decisions

- Introduce only the event/created_at/id composite index.
- Defer additional status and category indexes.
- Defer trigram search indexes until actual combined
  Filament search queries are profiled.
- Preserve all existing unique constraints, foreign keys,
  authorization and approved interface designs.

### Regression

- SQLite: 1026 passed, 8 skipped, 5009 assertions.
- Duration: 90.29 seconds.
- PostgreSQL migration and rollback passed.

### Limitations

- Synthetic single-query measurements.
- Temporary-table writes exclude normal WAL durability
  and full foreign-key enforcement.
- Application-level latency and concurrent capacity
  have not been established.
- 3000 concurrent active users remain unverified.
- Production migration locking requires separate review.

### Benchmark reproducibility

- Initial read benchmarks represent pre-migration conditions.
- The permanent attendee index must be accounted for when
  reproducing the original read baseline.
- Write benchmarks exclude copied experimental and permanent
  candidate indexes before constructing their comparison.
- All modifying benchmark scripts must run exclusively
  against the isolated synthetic performance database.
- Temporary-table results do not establish production
  transaction throughput or concurrent application capacity.
