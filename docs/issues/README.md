# Phase 1 issues — build order

Five tracer-bullet vertical slices. Each is independently demoable and ends
**green** (a curl/command you can run). Build them in order; each depends on the
prior. Deep modules are built **with their Pest unit tests** in the slice that
introduces them (tested against the appliance's `test_np_*.py` as the oracle) — there
is no separate "write the tests" slice.

| # | Slice | Demoable when | Deep modules (+ test) |
|---|---|---|---|
| [01](01-scaffold-auth-health.md) | Scaffold + device auth + `/health` | `/health` 200, bad token 401, seeded token 200 | — |
| [02](02-ingest-recognize.md) | `POST /ingest` recognizes an upload | a fixture WAV → `{matched:true, title, …}` | RecognitionParser |
| [03](03-nowplaying-state.md) | `GET /nowplaying` serves state | after ingest → `playing` + advancing `position_s` + `cover_url`; misses/stale → `idle` + `recent[]` | StateDeriver, ProgressCalculator, RecentRing, CloudinaryUrlBuilder |
| [04](04-metadata-worker.md) | Background metadata + `/album` + `/lyrics` | after `queue:work` → `duration_s` set, `/lyrics` string, `/album` tracklist | TracklistParser |
| [05](05-containerize.md) | Containerize + in-container songrec gate | image builds; a fixture WAV recognizes **inside** the running container | — |

**Phase-1 e2e-local gate** (design doc §9) is fully green after **04**; **05** adds
the container gate. **No deploy** until both are green.

## Conventions for each issue

- **Slice goal** — the one demoable outcome.
- **Depends on** — prior slices.
- **Build** — what to create/modify (no file paths pinned harder than needed).
- **Deep modules + oracle** — which pure modules + the Python `test_np_*.py` to port.
- **Acceptance** — the exact commands and expected output that make it green.
- **References** — design-doc section + the Python source to port from
  (`../nowplaying/<module>.py`, `../songid/web/server.py` as a second reference).
