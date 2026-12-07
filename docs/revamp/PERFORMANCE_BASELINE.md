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

## 2026-12-07 — Attendee Application Optimization

Environment: isolated PostgreSQL performance database.

Sample: 10 attendees across 10 registration events.

| Metric | Baseline | Optimized |
|---|---:|---:|
| Total queries | 16 | 7 |
| Payment setting queries | 10 | 1 |
| Relationship loading time | 73.871 ms | 12.504 ms |
| Private badge existence checks | 2 | 1 |

- Total query reduction: 56.25%.
- Payment setting query reduction: 90%.
- Private badge existence check reduction: 50%.
- Event payment settings are eagerly loaded in both
  attendee management query paths.
- Private badge storage priority and legacy public
  storage fallback remain intact.
- Targeted regression: 28 passed, 192 assertions.
- Execution time is a single sequential measurement
  and may be affected by cache warming.
- Complete Filament rendering and concurrent user
  capacity have not yet been measured.

## 2026-12-07 — Security Increment Infrastructure Revalidation

- Environment: isolated local PostgreSQL and Redis.
- Badge default concurrency: passed.
- Certificate PostgreSQL concurrency: passed.
- Real Redis certificate worker: passed.
- Infrastructure regression: 3 passed, 82 assertions,
  8.67 seconds.

| Certificate benchmark | Result |
|---|---:|
| Certificates issued | 10 |
| Enqueue time | 0.068 seconds |
| Worker time | 3.914 seconds |
| Total processing time | 3.983 seconds |
| Worker throughput | 2.55 certificates/second |

This is a small isolated benchmark. It does not establish
production throughput or concurrent application capacity.

Full application regression: 1057 passed, 8 skipped,
5167 assertions, 75.51 seconds.

No application performance improvement is inferred solely
from the regression execution time.

## 2026-12-07 — Attendee Display Evaluation Optimization

| Operation | Previous callbacks | Consolidated |
|---|---:|---:|
| Global schema visibility | 6 | 1 |
| Event schema visibility | 3 | 1 |
| Global badge display evaluation | 6 | 1 |
| Event badge display evaluation | 3 | 1 |

- Schema checks are consolidated per table configuration.
- Badge availability is reused per attendee model instance.
- Dedicated tests verify reuse and evaluator isolation.
- Actual action authorization remains independent.
- Callback reductions are conditional source-level
  expectations, not measured complete-page query counts.
- Full regression: 1078 passed, 8 skipped, 5257 assertions.
- PostgreSQL regression: 43 passed, 213 assertions.
- Actual page latency and concurrent-user capacity
  remain unverified.
