<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Now-Playing cloud — operator</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #0b0d12; color: #e7e9ee;
            font: 14px/1.45 system-ui, sans-serif; }
        header { position: sticky; top: 0; z-index: 5; display: flex; align-items: center;
            gap: 14px; flex-wrap: wrap; padding: 12px 20px; background: #0e1117ee;
            backdrop-filter: blur(6px); border-bottom: 1px solid #1d232e; }
        header h1 { font-size: 15px; margin: 0; font-weight: 600; }
        .spacer { flex: 1; }
        .pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px;
            border-radius: 999px; font-size: 12px; background: #181d27; border: 1px solid #262d3a; }
        .pill b { font-weight: 700; }
        .dot { width: 8px; height: 8px; border-radius: 50%; background: #6b7280; }
        .ok { background: #1f3326; border-color: #2f5a3d; } .ok .dot { background: #34d399; }
        .warn { background: #2f2a16; border-color: #5a4f23; } .warn .dot { background: #fbbf24; }
        .bad { background: #2a1416; border-color: #5b1f23; } .bad .dot { background: #f87171; }
        button.link { background: none; border: 1px solid #2a3340; color: #b6bdca;
            padding: 5px 11px; border-radius: 8px; font-size: 12px; cursor: pointer; }
        button.link:hover { color: #fff; border-color: #3a4658; }
        #updated { font-size: 12px; color: #6b7280; }
        main { padding: 20px; display: grid; gap: 16px;
            grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); }
        a.card { display: block; text-decoration: none; color: inherit; transition: border-color .15s; }
        a.card:hover { border-color: #3a4658; }
        .card { background: #141821; border: 1px solid #1f2632; border-radius: 14px; padding: 16px; }
        .card.playing { border-color: #2f5a3d; }
        .card .arrow { color: #4b5563; font-size: 13px; }
        .crow { display: flex; align-items: center; gap: 10px; }
        .crow h2 { font-size: 15px; margin: 0; flex: 1; }
        .badge { font-size: 11px; text-transform: uppercase; letter-spacing: .04em;
            padding: 3px 9px; border-radius: 999px; font-weight: 700; }
        .badge.playing { background: #14361f; color: #4ade80; }
        .badge.idle { background: #36300f; color: #fbbf24; }
        .badge.setup { background: #20242e; color: #94a3b8; }
        .np { display: flex; gap: 12px; margin: 14px 0 10px; }
        .np img { width: 64px; height: 64px; border-radius: 8px; object-fit: cover; background: #0c0f15; }
        .np .meta { min-width: 0; }
        .np .title { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .np .sub { color: #8b93a4; font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .bar { height: 5px; background: #1f2632; border-radius: 3px; overflow: hidden; margin: 8px 0 4px; }
        .bar > div { height: 100%; background: #3b82f6; transition: width .5s linear; }
        .time { display: flex; justify-content: space-between; font-size: 11px; color: #6b7280; }
        .chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
        .chip { font-size: 11px; padding: 3px 8px; border-radius: 6px; background: #181d27;
            border: 1px solid #262d3a; color: #8b93a4; }
        .chip.on { background: #14361f; border-color: #2f5a3d; color: #4ade80; }
        .stats { display: flex; gap: 16px; margin-top: 12px; font-size: 12px; color: #8b93a4; }
        .stats b { color: #e7e9ee; }
        .recent { margin-top: 12px; border-top: 1px solid #1f2632; padding-top: 10px; }
        .recent .r { display: flex; gap: 8px; align-items: center; font-size: 12px; padding: 3px 0; }
        .recent img { width: 22px; height: 22px; border-radius: 4px; object-fit: cover; background: #0c0f15; }
        .recent .rt { flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .recent .rt span { color: #6b7280; }
        .recent .ago { color: #6b7280; }
        .empty { color: #6b7280; padding: 40px; text-align: center; grid-column: 1 / -1; }
    </style>
</head>
<body>
    <header>
        <h1>Now-Playing cloud</h1>
        <span id="worker" class="pill"><span class="dot"></span><span>worker</span></span>
        <span id="failed" class="pill" style="display:none"></span>
        <span class="spacer"></span>
        <span id="updated">connecting…</span>
        <form method="POST" action="/logout">@csrf<button class="link">Sign out</button></form>
    </header>
    <main id="grid"><div class="empty">Loading…</div></main>

    <script>
        const fmtTime = s => s == null ? '–:––'
            : Math.floor(s / 60) + ':' + String(Math.floor(s % 60)).padStart(2, '0');
        const fmtAgo = s => s == null ? 'never'
            : s < 60 ? s + 's ago' : Math.floor(s / 60) + 'm' + (s % 60) + 's ago';

        function workerPill(q) {
            const el = document.getElementById('worker');
            let cls = 'ok', label = 'worker idle';
            if (q.pending > 0) {
                if (q.oldest_pending_age_s != null && q.oldest_pending_age_s > 60) {
                    cls = 'bad'; label = `worker STALLED — ${q.pending} jobs, oldest ${fmtAgo(q.oldest_pending_age_s)}`;
                } else { cls = 'warn'; label = `worker busy — ${q.pending} pending`; }
            }
            el.className = 'pill ' + cls;
            el.innerHTML = `<span class="dot"></span><span>${label}</span>`;

            const f = document.getElementById('failed');
            if (q.failed > 0) { f.style.display = ''; f.className = 'pill bad';
                f.innerHTML = `<span class="dot"></span><span><b>${q.failed}</b> failed jobs</span>`; }
            else f.style.display = 'none';
        }

        function deviceCard(d) {
            const t = d.track, e = d.enrichment;
            const cover = t && t.cover_url ? `<img src="${t.cover_url}" alt="">`
                : `<img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg'/%3E" alt="">`;
            const np = t ? `
                <div class="np">${cover}
                    <div class="meta">
                        <div class="title">${esc(t.title) || '—'}</div>
                        <div class="sub">${esc(t.artist) || ''}</div>
                        <div class="sub">${esc(t.album) || ''}</div>
                    </div>
                </div>` : '<div class="np"><div class="sub">No track yet</div></div>';

            const pct = (d.position_s != null && d.duration_s) ? Math.min(100, d.position_s / d.duration_s * 100) : 0;
            const bar = d.state === 'playing' ? `
                <div class="bar"><div style="width:${pct}%"></div></div>
                <div class="time"><span>${fmtTime(d.position_s)}</span><span>${fmtTime(d.duration_s)}</span></div>` : '';

            const chips = e ? `<div class="chips">
                <span class="chip ${e.resolved ? 'on' : ''}">${e.resolved ? '✓' : '…'} metadata${e.fetched_ago_s != null ? ' ' + fmtAgo(e.fetched_ago_s) : ''}</span>
                <span class="chip ${e.duration ? 'on' : ''}">${e.duration ? '✓' : '–'} duration</span>
                <span class="chip ${e.lyrics ? 'on' : ''}">${e.lyrics ? '✓' : '–'} lyrics</span>
            </div>` : '';

            const recent = d.recent && d.recent.length ? `<div class="recent">` +
                d.recent.map(r => `<div class="r">
                    ${r.cover_url ? `<img src="${r.cover_url}" alt="">` : '<img alt="">'}
                    <div class="rt">${esc(r.title)} <span>· ${esc(r.artist)}</span></div>
                    <div class="ago">${fmtAgo(r.heard_ago_s)}</div>
                </div>`).join('') + `</div>` : '';

            return `<a class="card ${d.state}" href="/dashboard/device/${d.id}">
                <div class="crow">
                    <h2>${esc(d.name)} <span style="color:#6b7280;font-weight:400;font-size:12px">#${d.id}</span></h2>
                    <span class="badge ${d.state}">${d.state}</span>
                    <span class="arrow">details ›</span>
                </div>
                ${np}${bar}${chips}
                <div class="stats">
                    <span>ingest <b>${fmtAgo(d.last_ingest_ago_s)}</b></span>
                    <span>misses <b>${d.miss_count}</b></span>
                    <span>recent <b>${d.recent_count}</b></span>
                </div>
                ${recent}
            </a>`;
        }

        function esc(s) { return s == null ? '' : String(s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

        async function tick() {
            try {
                const r = await fetch('/dashboard/data', { headers: { 'Accept': 'application/json' } });
                if (r.status === 401 || r.status === 419) { location.href = '/login'; return; }
                const data = await r.json();
                workerPill(data.queue);
                const grid = document.getElementById('grid');
                grid.innerHTML = data.devices.length
                    ? data.devices.map(deviceCard).join('')
                    : '<div class="empty">No devices registered yet.</div>';
                document.getElementById('updated').textContent =
                    'updated ' + new Date().toLocaleTimeString();
            } catch (err) {
                document.getElementById('updated').textContent = 'offline — retrying…';
            }
        }

        tick();
        setInterval(tick, 2000);
    </script>
</body>
</html>
