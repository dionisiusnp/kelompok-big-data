<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Alur Data — Mentah ke Dashboard</title>
<style>
  * { box-sizing: border-box; }
  body { margin:0; font-family: system-ui, sans-serif; background:#F6F5F1; color:#1F2421; padding:40px 48px; }
  a.btn-link { color:#6B7280; font-size:13px; }
  .card { background:#FFFFFF; border:1px solid #E5E3DD; border-radius:16px; padding:20px 24px; margin-bottom:16px; }
  .stage { display:flex; gap:16px; }
  .stage-marker { display:flex; flex-direction:column; align-items:center; }
  .stage-dot { width:32px; height:32px; border-radius:999px; background:#0F766E; color:#fff; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:14px; flex-shrink:0; }
  .stage-dot.skip { background:#9CA3AF; }
  .stage-line { width:2px; flex:1; background:#E5E3DD; margin:4px 0; }
  .stage-body { flex:1; padding-bottom:24px; }
  .stage-title { font-size:15px; font-weight:700; margin:0 0 4px; }
  .stage-sub { font-size:12px; color:#8A8578; margin-bottom:10px; }
  .kv { font-size:13px; margin-bottom:6px; }
  .kv strong { color:#374151; }
  .box { background:#F7F6F1; border:1px solid #E5E3DD; border-radius:10px; padding:10px 12px; font-size:13px; margin-top:6px; }
  .token { display:inline-block; background:#CCFBF1; color:#0F766E; padding:2px 8px; border-radius:999px; font-size:12px; margin:2px; }
  .badge { font-size:11px; font-weight:700; padding:3px 10px; border-radius:999px; }
  .badge-ok { background:#CCFBF1; color:#0F766E; }
  .badge-skip { background:#F1F0EC; color:#6B7280; }
  .pick-form { display:flex; gap:8px; align-items:center; margin-top:10px; }
  .pick-form input { padding:6px 10px; border:1px solid #E5E3DD; border-radius:8px; font-size:13px; width:100px; }
  .pick-form button { padding:6px 12px; border:none; border-radius:8px; background:#475569; color:#fff; font-size:12px; cursor:pointer; }
  .sample-link { font-size:12px; margin-right:8px; }
</style>
</head>
<body>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
  <h1 style="font-size:22px; margin:0;">Alur Data: Mentah → Dashboard</h1>
  <a href="{{ route('admin.index') }}" class="btn-link">← Admin Panel</a>
</div>

<div class="card">
  <div style="font-size:13px; color:#6B7280; margin-bottom:8px;">Pilih ulasan lain untuk ditelusuri:</div>
  @foreach($sampleIds as $id)
    <a class="sample-link" href="{{ route('admin.pipeline', ['clean_id' => $id]) }}">#{{ $id }}</a>
  @endforeach
  <a class="sample-link" href="{{ route('admin.pipeline', ['random' => 1]) }}" style="font-weight:700;">🔀 Acak</a>

  <form method="GET" action="{{ route('admin.pipeline') }}" class="pick-form">
    <input type="number" name="clean_id" placeholder="ID clean" value="{{ $clean->id ?? '' }}">
    <button type="submit">Lihat</button>
  </form>
</div>

@if($empty)
  <div class="card" style="text-align:center; color:#6B7280; padding:40px;">
    Belum ada data yang bisa ditelusuri. Jalankan import &amp; cleaning dulu di <a href="{{ route('admin.index') }}">Admin Panel</a>.
  </div>
@else

<div class="card">
  <div class="stage">
    <div class="stage-marker"><div class="stage-dot">1</div><div class="stage-line"></div></div>
    <div class="stage-body">
      <div class="stage-title">Data Mentah — tabel <code>reviews_raw</code></div>
      <div class="stage-sub">Baris asli hasil import JSON, belum diproses sama sekali.</div>
      <div class="kv"><strong>Reviewer:</strong> {{ $maskedName }} <span style="color:#9CA3AF;">(nama asli disamarkan)</span></div>
      <div class="kv"><strong>Rating:</strong> {{ $raw->rating ?? 'tidak ada' }}</div>
      <div class="box">{{ $raw->text }}</div>
    </div>
  </div>

  <div class="stage">
    <div class="stage-marker"><div class="stage-dot {{ $usable ? '' : 'skip' }}">2</div><div class="stage-line"></div></div>
    <div class="stage-body">
      <div class="stage-title">Cleaning — tabel <code>reviews_clean</code></div>
      <div class="stage-sub">Deteksi balasan pemilik, normalisasi teks, dedup, flag kualitas.</div>
      <div class="kv"><strong>quality_flag:</strong>
        <span class="badge {{ $usable ? 'badge-ok' : 'badge-skip' }}">{{ $clean->quality_flag }}</span>
        @if($clean->is_reply_removed) <span class="badge badge-skip">balasan pemilik dibuang</span> @endif
        @if($clean->rating_text_signal === 'empty_text')
          <span class="badge" style="background:#FEE2E2; color:#991B1B;">rating tinggi, teks kosong</span>
        @elseif($clean->rating_text_signal === 'short_text')
          <span class="badge" style="background:#FEE2E2; color:#991B1B;">rating tinggi, teks ≤2 kata</span>
        @endif
      </div>
      @if($usable)
        <div class="kv"><strong>text_clean</strong> (buat LDA — lowercase, stopword &amp; URL dibuang nanti di tahap korpus):</div>
        <div class="box">{{ $clean->text_clean ?: '(kosong)' }}</div>

        @if($cleaningExplain)
          <div class="box" style="margin-top:6px; background:#FFFBEB;">
            <div style="font-weight:700; margin-bottom:6px;">Apa yang berubah dari teks asli:</div>
            <ul style="margin:0; padding-left:18px;">
              <li>Huruf besar → kecil (lowercase), seluruhnya.</li>
              @if(count($cleaningExplain['urls_removed']) > 0)
                <li><strong>URL dibuang:</strong>
                  @foreach($cleaningExplain['urls_removed'] as $url)<code>{{ $url }}</code>@if(!$loop->last), @endif @endforeach
                </li>
              @endif
              @if(count($cleaningExplain['stripped_characters']) > 0)
                <li><strong>Tanda baca/emoji dibuang:</strong>
                  @foreach($cleaningExplain['stripped_characters'] as $ch)<code>{{ $ch }}</code>@if(!$loop->last) @endif @endforeach
                </li>
              @endif
              @if(count($cleaningExplain['repeated_letter_fixes']) > 0)
                <li><strong>Huruf berulang dikompres:</strong>
                  @foreach($cleaningExplain['repeated_letter_fixes'] as $before => $after)
                    "{{ $before }}"→"{{ $after }}"@if(!$loop->last), @endif
                  @endforeach
                </li>
              @endif
              @if(count($cleaningExplain['slang_replacements']) > 0)
                <li><strong>Slang dipetakan ke kata baku:</strong>
                  @foreach($cleaningExplain['slang_replacements'] as $before => $after)
                    "{{ $before }}"→"{{ $after }}"@if(!$loop->last), @endif
                  @endforeach
                </li>
              @endif
              @if(count($cleaningExplain['urls_removed']) === 0 && count($cleaningExplain['stripped_characters']) === 0 && count($cleaningExplain['repeated_letter_fixes']) === 0 && count($cleaningExplain['slang_replacements']) === 0)
                <li style="color:#9CA3AF;">Tidak ada URL/tanda baca/huruf berulang/slang terdeteksi — teks aslinya sudah bersih.</li>
              @endif
            </ul>
          </div>
        @endif

        <div class="kv" style="margin-top:8px;"><strong>text_light</strong> (buat BERTopic — struktur kalimat dipertahankan):</div>
        <div class="box">{{ $clean->text_light ?: '(kosong)' }}</div>
        @if($newlineCount > 0)
          <div class="box" style="margin-top:6px; background:#FFFBEB;">{{ $newlineCount }} baris baru (newline) di teks asli digabung jadi satu spasi — struktur kata & kalimat lain dipertahankan apa adanya.</div>
        @endif
      @elseif($clean->is_reply_removed)
        <div class="box">Ulasan ini terdeteksi sebagai <strong>balasan pemilik kampus</strong> (diawali "Hi kak," dan menyebut nama institusi) — dibuang sebelum normalisasi, bukan ulasan dari reviewer asli.</div>
      @else
        <div class="box">Ulasan ini <strong>tidak dipakai</strong> untuk pemodelan (quality_flag = {{ $clean->quality_flag }}) — berhenti di tahap ini.</div>
      @endif
    </div>
  </div>

  <div class="stage">
    <div class="stage-marker"><div class="stage-dot {{ $usable ? '' : 'skip' }}">3</div><div class="stage-line"></div></div>
    <div class="stage-body">
      <div class="stage-title">Korpus — file <code>storage/app/corpus/*.jsonl</code></div>
      <div class="stage-sub">Tokenisasi + buang stopword (LDA) atau teks utuh (BERTopic).</div>

      <div class="kv"><strong>LDA:</strong>
        @if($ldaIncluded)
          <span class="badge badge-ok">masuk korpus ({{ count($ldaTokens) }} token bermakna)</span>
        @else
          <span class="badge badge-skip">dikeluarkan — token bermakna &lt; 3 setelah stopword dibuang</span>
        @endif
      </div>
      @if(count($ldaTokens) > 0)
        <div style="margin-top:6px;">
          @foreach($ldaTokens as $token)<span class="token">{{ $token }}</span>@endforeach
        </div>
      @endif

      <div class="kv" style="margin-top:12px;"><strong>BERTopic:</strong>
        @if($bertopicIncluded)
          <span class="badge badge-ok">masuk korpus (teks utuh dipakai apa adanya)</span>
        @else
          <span class="badge badge-skip">dikeluarkan — text_light kosong</span>
        @endif
      </div>
    </div>
  </div>

  <div class="stage">
    <div class="stage-marker"><div class="stage-dot {{ ($ldaDoc || $bertopicDoc) ? '' : 'skip' }}">4</div><div class="stage-line"></div></div>
    <div class="stage-body">
      <div class="stage-title">Topic Modeling — tabel <code>topic_runs</code> / <code>topics</code> / <code>topic_documents</code></div>
      <div class="stage-sub">Hasil assignment topik dari run aktif saat ini.</div>

      <div class="kv"><strong>LDA (run #{{ $ldaRun?->id ?? '—' }}):</strong>
        @if($ldaDoc && $ldaDoc->topic)
          masuk <strong>Topik {{ $ldaDoc->topic->topic_no }} — {{ $ldaDoc->topic->label ?? '(belum dinamai)' }}</strong>
          ({{ $ldaDoc->topic->share_pct }}% dari semua dokumen LDA)
        @elseif(!$ldaRun)
          <span class="badge badge-skip">belum ada run LDA aktif</span>
        @else
          <span class="badge badge-skip">tidak diproses (dikeluarkan di tahap korpus)</span>
        @endif
      </div>

      <div class="kv" style="margin-top:8px;"><strong>BERTopic (run #{{ $bertopicRun?->id ?? '—' }}):</strong>
        @if($bertopicDoc && $bertopicDoc->topic)
          @if($bertopicDoc->topic->topic_no === -1)
            masuk <strong>Outlier</strong> — tidak cukup mirip dokumen lain, tidak dipaksa masuk topik manapun
          @else
            masuk <strong>Topik {{ $bertopicDoc->topic->topic_no }} — {{ $bertopicDoc->topic->label ?? '(belum dinamai)' }}</strong>
            ({{ $bertopicDoc->topic->share_pct }}% dari semua dokumen BERTopic)
          @endif
        @elseif(!$bertopicRun)
          <span class="badge badge-skip">belum ada run BERTopic aktif</span>
        @else
          <span class="badge badge-skip">tidak diproses (dikeluarkan di tahap korpus)</span>
        @endif
      </div>
    </div>
  </div>

  <div class="stage">
    <div class="stage-marker"><div class="stage-dot {{ ($ldaDoc || $bertopicDoc) ? '' : 'skip' }}">5</div></div>
    <div class="stage-body">
      <div class="stage-title">Dashboard — <code>/?view=...</code></div>
      <div class="stage-sub">Ulasan ini ikut membentuk angka-angka berikut yang kamu lihat di dashboard publik.</div>
      <ul style="font-size:13px; margin:0; padding-left:18px;">
        <li>Kartu <strong>"Total Ulasan"</strong> dan <strong>"Rata-rata Rating"</strong> — dihitung dari semua <code>reviews_raw</code>, termasuk baris ini.</li>
        @if($usable)
          <li>Kartu <strong>"Ulasan Berteks"</strong> — ikut dihitung karena punya teks.</li>
        @endif
        @if($ldaDoc && $ldaDoc->topic)
          <li>Bar <strong>"Distribusi Topik"</strong> dan kartu <strong>"Detail Topik"</strong> mode LDA — berkontribusi ke topik "{{ $ldaDoc->topic->label ?? 'Topik '.$ldaDoc->topic->topic_no }}".
            <a href="{{ route('dashboard.index', ['view' => 'lda']) }}" target="_blank">Lihat di dashboard →</a></li>
        @endif
        @if($bertopicDoc && $bertopicDoc->topic)
          <li>Bar <strong>"Distribusi Topik"</strong> dan kartu <strong>"Detail Topik"</strong> mode BERTopic — berkontribusi ke
            {{ $bertopicDoc->topic->topic_no === -1 ? 'kartu outlier' : '"'.($bertopicDoc->topic->label ?? 'Topik '.$bertopicDoc->topic->topic_no).'"' }}.
            <a href="{{ route('dashboard.index', ['view' => 'bertopic']) }}" target="_blank">Lihat di dashboard →</a></li>
        @endif
        @if(!$usable)
          <li style="color:#9CA3AF;">Tidak berkontribusi ke bagian topik manapun — berhenti di tahap cleaning.</li>
        @endif
      </ul>
    </div>
  </div>
</div>

@endif

</body>
</html>
