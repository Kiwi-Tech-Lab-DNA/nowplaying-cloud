<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $device->name }} — board detail</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #0b0d12; color: #e7e9ee; font: 14px/1.45 system-ui, sans-serif; }
        a { color: #60a5fa; text-decoration: none; } a:hover { text-decoration: underline; }
        header { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 14px;
            flex-wrap: wrap; padding: 12px 20px; background: #0e1117ee; backdrop-filter: blur(6px);
            border-bottom: 1px solid #1d232e; }
        header h1 { font-size: 16px; margin: 0; font-weight: 600; }
        .spacer { flex: 1; }
        #updated { font-size: 12px; color: #6b7280; }
        button.link { background: none; border: 1px solid #2a3340; color: #b6bdca; padding: 5px 11px;
            border-radius: 8px; font-size: 12px; cursor: pointer; }
        .badge { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; padding: 3px 9px;
            border-radius: 999px; font-weight: 700; }
        .badge.playing { background: #14361f; color: #4ade80; }
        .badge.idle { background: #36300f; color: #fbbf24; }
        .badge.setup { background: #20242e; color: #94a3b8; }
        main { padding: 20px; max-width: 1200px; margin: 0 auto; }
        .row { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); margin-bottom: 16px; }
        .panel { background: #141821; border: 1px solid #1f2632; border-radius: 14px; padding: 16px; }
        .panel h3 { margin: 0 0 12px; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: #8b93a4; font-weight: 600; }
        .metric { font-size: 26px; font-weight: 700; }
        .metric small { font-size: 13px; color: #6b7280; font-weight: 400; }
        .sub { color: #8b93a4; font-size: 12px; margin-top: 4px; }
        .cols { display: grid; gap: 16px; grid-template-columns: 1fr 1fr; align-items: start; }
        @media (max-width: 820px) { .cols { grid-template-columns: 1fr; } }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { text-align: left; color: #6b7280; font-weight: 500; font-size: 11px; text-transform: uppercase;
            letter-spacing: .04em; padding: 4px 8px; border-bottom: 1px solid #1f2632; }
        td { padding: 6px 8px; border-bottom: 1px solid #171c26; vertical-align: middle; }
        td img { width: 28px; height: 28px; border-radius: 5px; object-fit: cover; background: #0c0f15; vertical-align: middle; }
        .vendor { display: flex; justify-content: space-between; padding: 7px 0; border-bottom: 1px solid #171c26; }
        .vendor:last-child { border: 0; }
        .vendor .name { color: #cdd3de; }
        .vendor .v { color: #8b93a4; font-size: 13px; }
        .ok { color: #4ade80; } .no { color: #f87171; } .dim { color: #6b7280; }
        .feed { max-height: 560px; overflow: auto; }
        .ev { display: flex; gap: 9px; align-items: baseline; padding: 5px 0; border-bottom: 1px solid #141823; font-size: 13px; }
        .ev .dot { font-size: 10px; }
        .ev .lbl { width: 96px; color: #9aa3b2; flex-shrink: 0; }
        .ev .txt { flex: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ev .meta { color: #6b7280; font-size: 12px; flex-shrink: 0; }
        .pill { font-size: 11px; padding: 2px 7px; border-radius: 6px; background: #181d27; border: 1px solid #262d3a; color: #8b93a4; }
        tr.clickable { cursor: pointer; } tr.clickable:hover { background: #171c26; }
        td .arrow { color: #4b5563; }
        .modal { display: none; position: fixed; inset: 0; background: #000a; z-index: 20; padding: 40px 20px; overflow: auto; }
        .modal.open { display: block; }
        .sheet { max-width: 640px; margin: 0 auto; background: #141821; border: 1px solid #262d3a; border-radius: 14px; }
        .sheet-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; padding: 16px 18px;
            border-bottom: 1px solid #1f2632; position: sticky; top: 0; background: #141821; border-radius: 14px 14px 0 0; }
        .lm-title { font-weight: 600; font-size: 15px; }
        .lm-body { padding: 16px 18px; line-height: 1.7; font-size: 14px; }
        .lm-body .gap { height: 12px; }
        .lm-meta { font-size: 12px; margin-bottom: 12px; }
        .lm-section { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #8b93a4;
            font-weight: 600; margin: 16px 0 8px; border-top: 1px solid #1f2632; padding-top: 12px; }
        .trk { display: flex; gap: 10px; padding: 3px 0; }
        .trk .tn { width: 22px; text-align: right; color: #4b5563; }
        .trk .tt { flex: 1; }
        .trk.cur { color: #6ea8fe; font-weight: 600; }
        .trk.cur .tn { color: #6ea8fe; }
        .trk-lyr { cursor: pointer; }
        .trk-lyr:hover { color: #6ea8fe; }
        .cat td input[type=text] { width: 100%; background: #0e1117; border: 1px solid #262d3a; color: #e7e9ee;
            border-radius: 6px; padding: 4px 8px; font: inherit; font-size: 13px; }
        .cat td.n { width: 46px; color: #6b7280; text-align: right; }
        .cat td.c { width: 28px; }
        .cat tr.off td { opacity: .55; }
    </style>
</head>
<body>
    <header>
        <a href="/dashboard">‹ fleet</a>
        <h1>{{ $device->name }} <span class="dim" style="font-weight:400;font-size:13px">#{{ $device->id }}</span></h1>
        <span id="state" class="badge setup">—</span>
        <span class="spacer"></span>
        <a href="/dashboard/device/{{ $device->id }}/presets" class="link" style="text-decoration:none">Presets ›</a>
        <span id="updated">connecting…</span>
        <form method="POST" action="/logout">@csrf<button class="link">Sign out</button></form>
    </header>

    <main>
        <div class="row" id="metrics"></div>
        <div class="cols">
            <div>
                <div class="panel" style="margin-bottom:16px">
                    <h3>Vendor calls (24h)</h3>
                    <div id="vendors"><div class="dim">—</div></div>
                </div>
                <div class="panel">
                    <h3>Albums recognized</h3>
                    <table><thead><tr><th></th><th>Album</th><th>Heard</th><th>Lyrics</th></tr></thead>
                        <tbody id="albums"></tbody></table>
                </div>
            </div>
            <div class="panel">
                <h3>Activity timeline</h3>
                <div class="feed" id="feed"></div>
            </div>
        </div>

        {{-- Builder catalog: which reported library modes the appliance offers, + label overrides.
             The Pi caches GET /api/catalog as catalog.json; untick = gone from the Builder's pickers. --}}
        <form method="POST" action="/dashboard/device/{{ $device->id }}/catalog" class="panel" style="margin-top:16px">
            @csrf
            <h3>Builder catalog <span class="dim" style="text-transform:none;letter-spacing:0;font-weight:400">— ticked modes are offered on the appliance; label overrides the library name</span></h3>
            @if ($modes->isEmpty())
                <div class="dim">No library reported yet — the appliance sends it on start and every 10 min.</div>
            @else
                <div class="cols">
                    @foreach (['panel' => 'Panel', 'strip' => 'Strip'] as $seg => $title)
                        <div>
                            <h3>{{ $title }} <span class="dim">({{ ($modes[$seg] ?? collect())->count() }})</span></h3>
                            <table class="cat">
                                @foreach ($modes[$seg] ?? [] as $m)
                                    <tr class="{{ $m->enabled ? '' : 'off' }}">
                                        <td class="c"><input type="checkbox" name="enabled[{{ $seg }}][{{ $m->slot }}]" value="1" @checked($m->enabled)></td>
                                        <td class="n">{{ $m->slot }}</td>
                                        <td><input type="text" name="label[{{ $seg }}][{{ $m->slot }}]" value="{{ $m->label }}" placeholder="{{ $m->name }}" maxlength="22"></td>
                                        <td class="c">{{ $m->audio ? '♪' : '' }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:12px"><button class="link">Save catalog</button></div>
            @endif
        </form>
    </main>

    <div id="lyricsModal" class="modal" onclick="if(event.target===this)closeLyrics()">
        <div class="sheet">
            <div class="sheet-head">
                <div><div class="lm-title">—</div><div class="lm-sub dim"></div></div>
                <div style="text-align:right;white-space:nowrap">
                    <span class="pill lm-src"></span>
                    <button class="link" onclick="closeLyrics()">✕</button>
                </div>
            </div>
            <div class="lm-body"></div>
        </div>
    </div>

    <script>
        const DEVICE_ID = {{ $device->id }};
        const esc = s => s == null ? '' : String(s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        const fmtAgo = s => s == null ? '—' : s < 60 ? s + 's' : s < 3600 ? Math.floor(s / 60) + 'm' : Math.floor(s / 3600) + 'h';
        const ms = v => v == null ? '—' : v >= 1000 ? (v / 1000).toFixed(1) + 's' : v + 'ms';
        const mmss = s => s == null ? '—' : Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');

        const EV = {
            'ingest.match':   { lbl: 'match',     dot: '🟢' },
            'ingest.miss':    { lbl: 'miss',      dot: '🟡' },
            'meta.duration':  { lbl: 'duration',  dot: '🔵' },
            'meta.tracklist': { lbl: 'tracklist', dot: '🔵' },
            'meta.lyrics':    { lbl: 'lyrics',    dot: '🔵' },
        };

        function metric(label, value, sub) {
            return `<div class="panel"><h3>${label}</h3><div class="metric">${value}</div>
                ${sub ? `<div class="sub">${sub}</div>` : ''}</div>`;
        }

        function vendorRow(name, s) {
            const rate = s.n ? Math.round(s.oks / s.n * 100) + '%' : '—';
            const extra = s.sources ? Object.entries(s.sources).map(([k, v]) => `${esc(k)} ${v}`).join(', ') : '';
            return `<div class="vendor"><span class="name">${name}</span>
                <span class="v"><b>${s.n}</b> calls · <span class="${s.n && s.oks ? 'ok' : 'dim'}">${rate} hit</span>
                · ${ms(s.avg_ms)} avg${extra ? ` · <span class="dim">${extra}</span>` : ''}</span></div>`;
        }

        async function tick() {
            let data;
            try {
                const r = await fetch(`/dashboard/device/${DEVICE_ID}/data`, { headers: { 'Accept': 'application/json' } });
                if (r.status === 401 || r.status === 419) { location.href = '/login'; return; }
                data = await r.json();
            } catch (e) { document.getElementById('updated').textContent = 'offline — retrying…'; return; }

            const d = data.device, ing = data.ingest;
            const st = document.getElementById('state');
            st.className = 'badge ' + d.state; st.textContent = d.state;

            const np = d.track ? `${esc(d.track.title)} · ${esc(d.track.artist)}` : 'no track';
            document.getElementById('metrics').innerHTML =
                metric('Match rate', ing.match_rate == null ? '—' : ing.match_rate + '<small>%</small>',
                    `${ing.matches} match · ${ing.misses} miss (24h)`) +
                metric('Ingest cadence', ing.cadence_per_min + '<small>/min</small>', 'last 10 min') +
                metric('Recognition', ms(ing.avg_recognize_ms), 'avg latency') +
                metric('Now playing', `<span style="font-size:15px">${np}</span>`,
                    d.state === 'playing' && d.duration_s ? `${Math.round(d.position_s)}s / ${d.duration_s}s` : `ingest ${fmtAgo(d.last_ingest_ago_s)} ago`);

            const v = data.vendors;
            document.getElementById('vendors').innerHTML =
                vendorRow('iTunes duration', v.duration) +
                vendorRow('iTunes tracklist', v.tracklist) +
                vendorRow('Lyrics', v.lyrics);

            document.getElementById('albums').innerHTML = data.albums.length
                ? data.albums.map(a => {
                    const canView = !!a.track_id; // enrichment row exists → tracklist + metadata
                    const lyr = a.lyrics
                        ? `<span class="ok">✓</span> <span class="dim">${esc(a.lyrics_source || '')}</span>`
                        : '<span class="dim">—</span>';
                    const lyrCell = canView ? `${lyr} <span class="arrow">›</span>` : lyr;
                    const attrs = canView
                        ? `class="clickable" data-id="${encodeURIComponent(a.track_id)}" data-title="${esc(a.title)}" data-artist="${esc(a.artist)}"`
                        : '';
                    return `<tr ${attrs}>
                        <td>${a.cover_url ? `<img src="${a.cover_url}" alt="">` : ''}</td>
                        <td>${esc(a.title)}<div class="dim">${esc(a.artist)}</div></td>
                        <td>${a.heard_count}× <span class="dim">${fmtAgo(secsAgo(a.last_heard_at, data.now))}</span></td>
                        <td>${lyrCell}</td>
                    </tr>`;
                }).join('')
                : '<tr><td colspan="4" class="dim">No albums yet.</td></tr>';

            document.getElementById('feed').innerHTML = data.events.length
                ? data.events.map(e => {
                    const c = EV[e.type] || { lbl: e.type, dot: '⚪' };
                    const okc = e.ok === false ? 'no' : e.ok === true ? 'ok' : 'dim';
                    const src = e.detail && e.detail.source ? ` · ${esc(e.detail.source)}` : '';
                    const err = e.detail && e.detail.error ? ` · <span class="no">${esc(e.detail.error).slice(0, 40)}</span>` : '';
                    const txt = e.title ? `${esc(e.title)} <span class="dim">· ${esc(e.artist)}</span>` : '<span class="dim">—</span>';
                    return `<div class="ev"><span class="dot">${c.dot}</span>
                        <span class="lbl ${okc}">${c.lbl}</span>
                        <span class="txt">${txt}${src}${err}</span>
                        <span class="meta">${ms(e.latency_ms)} · ${fmtAgo(e.ago_s)}</span></div>`;
                }).join('')
                : '<div class="dim">No activity recorded yet.</div>';

            document.getElementById('updated').textContent = 'updated ' + new Date().toLocaleTimeString();
        }

        function secsAgo(iso, nowIso) {
            if (!iso) return null;
            return Math.max(0, Math.round((new Date(nowIso) - new Date(iso)) / 1000));
        }

        // Track detail modal — metadata + tracklist + lyrics, lazy-fetched on row
        // click so the 2s poll stays light. Tracklist is a cache read (no iTunes call).
        async function openDetail(trackId, title, artist) {
            const m = document.getElementById('lyricsModal');
            m.querySelector('.lm-title').textContent = title || '—';
            m.querySelector('.lm-sub').textContent = artist || '';
            m.querySelector('.lm-src').textContent = '';
            m.querySelector('.lm-body').innerHTML = '<div class="dim">loading…</div>';
            m.classList.add('open');
            try {
                const r = await fetch(`/dashboard/track/${encodeURIComponent(trackId)}/detail`, { headers: { 'Accept': 'application/json' } });
                if (r.status === 401 || r.status === 419) { location.href = '/login'; return; }
                if (!r.ok) { m.querySelector('.lm-body').innerHTML = '<div class="no">Not found.</div>'; return; }
                const d = await r.json();
                m.querySelector('.lm-src').textContent = d.source || '';

                const meta = [
                    d.duration_s != null ? `Duration ${mmss(d.duration_s)}` : null,
                    d.source ? `Lyrics: ${esc(d.source)}` : 'No lyrics',
                    d.fetched_ago_s != null ? `enriched ${fmtAgo(d.fetched_ago_s)} ago` : null,
                ].filter(Boolean).join(' · ');
                let html = `<div class="lm-meta">${meta}</div>`;

                if (d.album && d.album.tracks.length) {
                    html += `<div class="lm-section">Tracklist · ${esc(d.album.title || '')}</div>`;
                    const albumArtist = d.album.artist || artist;
                    html += d.album.tracks.map(t => `<div class="trk${t.current ? ' cur' : ''}${t.has_lyrics ? ' trk-lyr' : ''}"${t.has_lyrics ? ` data-id="${encodeURIComponent(t.track_id)}" data-title="${esc(t.title)}" data-artist="${esc(albumArtist)}"` : ''}>
                        <span class="tn">${t.num ?? ''}</span>
                        <span class="tt">${esc(t.title)}</span>
                        <span class="td dim">${t.has_lyrics ? '♪ ' : ''}${t.duration_s != null ? mmss(t.duration_s) : ''}</span></div>`).join('');
                } else {
                    html += '<div class="lm-section">Tracklist</div><div class="dim">Unavailable.</div>';
                }

                html += '<div class="lm-section">Lyrics</div>';
                html += d.lines.length
                    ? d.lines.map(l => l === '' ? '<div class="gap"></div>' : `<div>${esc(l)}</div>`).join('')
                    : '<div class="dim">(none saved)</div>';

                m.querySelector('.lm-body').innerHTML = html;
            } catch (e) { m.querySelector('.lm-body').innerHTML = '<div class="no">Failed to load.</div>'; }
        }
        function closeLyrics() { document.getElementById('lyricsModal').classList.remove('open'); }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLyrics(); });
        document.addEventListener('click', e => {
            const row = e.target.closest('tr.clickable');
            if (row) { openDetail(decodeURIComponent(row.dataset.id), row.dataset.title, row.dataset.artist); return; }
            // Tracklist row inside the modal: re-open detail for the picked track.
            const trk = e.target.closest('.trk-lyr[data-id]');
            if (trk) openDetail(decodeURIComponent(trk.dataset.id), trk.dataset.title, trk.dataset.artist);
        });

        tick();
        setInterval(tick, 2000);
    </script>
</body>
</html>
