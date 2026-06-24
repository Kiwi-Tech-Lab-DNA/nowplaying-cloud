# 05 — Containerize + in-container `songrec` gate

**Slice goal:** the service builds into a Docker image that bundles a working
`songrec`, and a fixture WAV recognizes **inside the running container**. The
deploy-readiness gate — still **no actual deploy** in Phase 1.

**Depends on:** 04 (the full app + e2e-local green on the host) **and the Board 2 dev
phase** (`docs/board2-dev-phase.md`) — Board 2 is built + e2e-green against the local
service *before* the container/Traefik move. Deferred per that decision (2026-06-24).

## Build

- **`Dockerfile`** = the kiwi Laravel runtime template **+** `../songid/Dockerfile`'s
  two-stage headless-`songrec` build, lifted verbatim:
  - **Stage 1** (`rust:1-trixie`): `cargo install songrec --git
    https://github.com/marin-m/SongRec --tag 0.7.3 --no-default-features --root
    /usr/local` (deps: `libclang-dev pkg-config build-essential libasound2-dev
    libsoup-3.0-dev libpipewire-0.3-dev`). **trixie** base — `libsoup-3.0 ≥ 3.4`.
  - **Stage 2** (PHP runtime): copy `/usr/local/bin/songrec` in; install runtime libs
    (`libasound2t64 libsoup-3.0-0 libpipewire-0.3-0t64`); composer install; Laravel
    bits. Keep songid's **build-time assertion** `RUN songrec --help >/dev/null ||
    exit 1`.
- **Entrypoint:** migrate, config-cache, start php-fpm/nginx + `queue:work`
  (supervisor, as the kiwi template does). SQLite for the local container run;
  Postgres via env later.
- Document the local container run in the README.

## Deep modules + oracle

None.

## Acceptance

```bash
docker build -t nowplaying-cloud .          # stage-1 songrec assertion passes
docker run --rm -p 8000:80 -e ... nowplaying-cloud &
# songrec works INSIDE the container:
docker exec <id> songrec audio-file-to-recognized-song /app/tests/fixtures/today.wav | jq .track.title
# → the song title
# and the e2e flow over the container port:
curl -s -H "Authorization: Bearer $TOKEN" -F file=@tests/fixtures/today.wav localhost:8000/api/ingest   # matched:true
```

Green when: the image builds (songrec build-assert passes), `songrec` recognizes a
fixture WAV **inside** the container, and `/ingest`→`/nowplaying` works over the
container. **Deploy (provisioner / Traefik / Postgres) is the next phase, not this
one.**

## References

- Design doc §10 (deploy), §9 (e2e gate).
- Recipe: `../songid/Dockerfile`. Provisioner: `../kiwi-tech-lab-infra/app-provisioner`.
