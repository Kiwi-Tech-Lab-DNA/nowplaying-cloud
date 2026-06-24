# Board 2 dev phase — build Board 2 against the local service, before containerizing

**Status:** active (decided 2026-06-24). **Supersedes the ordering in** `docs/issues/README.md`:
issue **05 (containerize) is deferred** until Board 2 is built and e2e-green against this
service. This is a roadmap/sequencing note, not a code slice — there is **no new server
code** in this phase (the Board 2 contract surface was already built in slices 03–04).

## Decision

Build **Board 2** (the touch display) against the recognition service **running locally**
(`php artisan serve`, by hand) and only **then** do issue 05. Board 2 comes before the
container.

## Why (don't add the Docker variable while a consumer is still unbuilt)

Board 2 is the last unbuilt consumer of the frozen contract (`docs/cloud-service-design.md
§3`). The same logic that justified driving the **Board 1 real-hardware gate** before 05
applies here: prove the contract against the *actual* Board 2 firmware while the server is
a stable, inspectable local process — so any contract / format / cadence / state-scoping
mismatch is found **now**, not after the Docker + Traefik move muddies what changed.

The Board 1 hardware gate already passed against this same local service (2026-06-24): the
ESP32 drove `/health → /ingest → /nowplaying` at a **~33 s cadence** with **no 422s**, real
room audio matched (3 distinct tracks), and the worker enriched each with `duration_s` +
word-level lyrics. So the ingest half of the contract is proven on hardware; Board 2 closes
the read half.

## Running the service for Board 2 dev (manual, foreground — by design)

No daemon / systemd / container. Start the two processes by hand when you're working on
Board 2; they're fine to stop in between. (They die on reboot or when the shell exits —
that's expected here; just restart them.)

```bash
# 1) HTTP server, bound to the LAN (NOT loopback) so Board 2 can reach it.
php artisan serve --host=0.0.0.0 --port=8000
#    Host LAN IP is 192.168.1.163 (re-check: `ip route get 1.1.1.1`). If a previous
#    127.0.0.1:8000 dev server is still up it shadows this bind — kill it first.

# 2) Metadata worker — REQUIRED for Board 2: duration_s, lyrics_available, and the
#    /album tracklist all come from the `tracks` cache this worker fills. Raw playing/
#    idle state works without it, but the display will show null duration / no lyrics.
php artisan queue:work --queue=database --tries=1
```

Reachability check from off-box: `curl http://192.168.1.163:8000/api/health` →
`{"status":"ok",...}`. If the LAN IP changes under DHCP, update Board 2's base URL (or set
a DHCP reservation) — there's no hostname indirection yet.

## ⚠️ Board 2 uses the SAME device token as Board 1 (one appliance = one tenant)

`/nowplaying` is scoped to the authenticated Device: `NowPlayingController` reads
`$request->user()->current_track / last_ingest_at / miss_count`, and `recent[]` is
`device_id`-scoped (`RecentPlay`). **Board 2 must authenticate as the same Device that
Board 1 ingests under** — otherwise it reads a *different, empty* tenant and shows `idle`
forever. The `board1`/`board2` names are just labels; functionally there is **one Device =
one token per physical appliance**, shared by both boards.

- Reuse the existing appliance token (Board 1's), or list/rotate via `php artisan
  device:create <name>` — but whatever Board 2 sends must be the **same Device** Board 1
  uses, not a fresh one. (A fresh `device:create` makes a new, empty tenant.)

## Board 2's contract surface (already built — slices 03–04; `design §3`)

All `Authorization: Bearer <appliance-token>`:

- **`GET /nowplaying`** — poll ~3–5 s (`design §3.2`). Returns `state`
  (`setup|playing|idle`), and when `playing`: `track_id`, `title`, `artist`, `album`,
  `cover_url` (`res.cloudinary.com/...`, renders), `duration_s`, `position_s`
  (**server-relative — re-anchors every poll; read it, don't integrate locally**),
  `lyrics_available`, and `recent[]` (the idle mosaic). Track fields are null unless
  `playing` — that's the contract.
- **`GET /album/{id}`** — tap-a-cover tracklist with the heard track flagged `heard:true`;
  "Tracklist unavailable" path when the lookup misses (`design §3.x`).

## Exit criteria → then issue 05

Board 2 renders live `/nowplaying` (state, cover, position, recent mosaic) and `/album`
detail, driven by real Board 1 recognition, against this local service. When that's green:

- Proceed to **`docs/issues/05-containerize.md`** (now depends on **04 + this phase**).
- **Carry forward:** keep the default `NP_FRESHNESS_TIMEOUT` (90 s) — Board 1's measured
  ~33 s cadence and Board 2's ~3–5 s poll both sit comfortably under it, so no override is
  needed in the container env.
