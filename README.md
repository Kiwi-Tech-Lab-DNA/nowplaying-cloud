# nowplaying-cloud

The multi-tenant recognition **brain** for the Now-Playing ESP32 appliance. A room
mic on **Board 1** uploads audio; this service recognizes the song (via the
`songrec` binary), derives per-device now-playing state, and serves it to the two
ESP32 boards over five HTTPS endpoints. No Raspberry Pi, no on-device fingerprinting,
no vendor keys on the device.

**Stack:** Laravel (PHP 8.3) · Sanctum auth · Eloquent (SQLite local / Postgres prod)
· `database` queue · `songrec` recognition · Cloudinary cover art.

---

## Start here (fresh session)

1. **Read, in order:**
   - [`CONTEXT.md`](CONTEXT.md) — the glossary (tenant, ingest, miss, the three
     identities, server-relative position, …). Use these terms.
   - [`docs/cloud-service-design.md`](docs/cloud-service-design.md) — the **frozen
     contract**: the five endpoints' exact JSON, the state machine, the data model,
     the port map, the e2e gate. This is the spec the ESP32 firmware codes against —
     don't re-derive it.
   - [`docs/prd-phase1-recognition-service.md`](docs/prd-phase1-recognition-service.md)
     — scope, user stories, acceptance, what's out of scope.
   - `../nowplaying/docs/adr/0002-cloud-service-laravel-songrec.md` — *why* Laravel +
     `songrec` (and why **not** Python/shazamio). Settled; don't relitigate.
2. **Pick up the work** in [`docs/issues/`](docs/issues/) — five ordered
   tracer-bullet slices, each independently demoable, each ending green. Start at
   `01`. The index is [`docs/issues/README.md`](docs/issues/README.md).
3. **Build toward the e2e-local gate** (§9 of the design doc). Phase 1 ends when a
   recorded WAV round-trips `/ingest → /nowplaying`/`/lyrics`/`/album` locally **and**
   `songrec` recognizes a fixture WAV inside the built container. **No deploy until
   the gate is green.**

## Ground rules

- **The appliance's Python is the spec, not a dependency.** Port `recognizer.py` +
  the pure `np_*` modules from `../nowplaying`; test the six deep modules against
  their `test_np_*.py` as the oracle. `np_idle` ports; **`np_silence`/`np_setup` do
  not** (those are edge/board concerns).
- **`songrec 0.7.3` is installed locally** (`/usr/bin/songrec`) — `songrec
  audio-file-to-recognized-song <wav>` emits the same Shazam JSON `recognizer.py`
  parses. Container build recipe = the two-stage headless build in `../songid`'s
  `Dockerfile`.
- **All vendor calls are best-effort** (songrec / iTunes / NetEase / LRCLIB) — never
  raise onto a request path. `/ingest` recognizes inline; duration/tracklist/lyrics
  go to the queue.
- **Secrets stay in env** (`CLOUDINARY_URL`, device tokens). Redact real values from
  commits.

## Layout (once scaffolded)

```
app/                  Laravel app (controllers, models, jobs)
  Recognition/        the deep modules (RecognitionParser, RecentRing, StateDeriver,
                      ProgressCalculator, TracklistParser, CloudinaryUrlBuilder)
config/nowplaying.php T (freshness) + IDLE_AFTER + Cloudinary sizes
database/             migrations + a dev-device seeder
tests/                Pest — unit tests for the six deep modules
docs/                 CONTEXT (root), design, PRD, issues/
Dockerfile            Laravel runtime + songid's headless-songrec build stage
```
