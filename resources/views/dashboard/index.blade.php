<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Pola Keluhan Ulasan Google Maps — Universitas Dinamika</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, sans-serif; background:#F6F5F1; color:#1F2421; }
  a { color:#0F766E; text-decoration:none; }
  .card { background:#FFFFFF; border:1px solid #E5E3DD; border-radius:16px; padding:20px 22px; }
  .grid-cards { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px,1fr)); gap:16px; margin-bottom:20px; }
  .grid-two { display:grid; grid-template-columns:repeat(auto-fit, minmax(420px,1fr)); gap:20px; margin-bottom:20px; }
  .grid-topics { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px,1fr)); gap:14px; }
  .bar-track { flex:1; height:10px; background:#ECEAE4; border-radius:999px; overflow:hidden; }
  .bar-fill { height:10px; border-radius:999px; }
  .toggle-btn { padding:10px 18px; border-radius:999px; font-weight:600; font-size:14px; border:none; cursor:pointer; }
  .label-upper { font-size:12px; font-weight:700; letter-spacing:0.05em; text-transform:uppercase; color:#8A8578; }
  .topic-name { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .badge { font-size:12px; font-weight:700; padding:3px 10px; border-radius:999px; white-space:nowrap; }
</style>
</head>
<body>
<div style="width:100%; min-height:100vh; padding:40px 48px 56px;">

@if($empty)
  <div class="card" style="text-align:center; padding:48px 24px;">
    <h1 style="margin:0 0 12px;">Dashboard belum tersedia</h1>
    <p style="color:#6B7280;">{{ $emptyMessage }}</p>
  </div>
@else
  <div style="display:flex; flex-wrap:wrap; gap:20px; justify-content:space-between; align-items:flex-start; margin-bottom:28px;">
    <div>
      <div class="label-upper">Data Nyata</div>
      <h1 style="margin:0; font-size:28px; font-weight:800;">Dashboard Pola Keluhan Ulasan Google Maps</h1>
      <div style="font-size:14px; color:#6B7280;">Universitas Dinamika · Perbandingan LDA dan BERTopic</div>
    </div>
    <div style="display:flex; gap:4px; background:#FFFFFF; border:1px solid #E5E3DD; border-radius:999px; padding:4px;">
      <a href="?view=lda&period={{ $period }}"><button class="toggle-btn" style="{{ $view === 'lda' ? 'background:#0F766E;color:#fff;' : 'background:transparent;color:#6B7280;' }}">LDA</button></a>
      <a href="?view=bertopic&period={{ $period }}"><button class="toggle-btn" style="{{ $view === 'bertopic' ? 'background:#B45309;color:#fff;' : 'background:transparent;color:#6B7280;' }}">BERTopic</button></a>
      <a href="?view=compare&period={{ $period }}"><button class="toggle-btn" style="{{ $view === 'compare' ? 'background:#475569;color:#fff;' : 'background:transparent;color:#6B7280;' }}">Bandingkan Keduanya</button></a>
    </div>
  </div>

  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
    <div style="display:flex; gap:6px; align-items:center;">
      <span style="font-size:13px; color:#6B7280; font-weight:600;">Periode:</span>
      @php
        $periodOptions = [
          'all' => 'Semua waktu',
          '30d' => '30 hari terakhir',
          '90d' => '90 hari terakhir',
          '180d' => '6 bulan terakhir',
          '365d' => '1 tahun terakhir',
        ];
      @endphp
      @foreach($periodOptions as $key => $labelText)
        <a href="?view={{ $view }}&period={{ $key }}">
          <button class="toggle-btn" style="padding:6px 14px; font-size:12px; {{ $period === $key ? 'background:#1F2421;color:#fff;' : 'background:#FFFFFF;color:#6B7280;border:1px solid #E5E3DD;' }}">{{ $labelText }}</button>
        </a>
      @endforeach
    </div>
    <div style="font-size:12px; color:#9CA3AF; max-width:420px;">
      ⓘ Tanggal hasil estimasi dari waktu relatif Google Maps ("9 bulan lalu"), meleset beberapa hari–minggu — bukan tanggal pasti.
    </div>
  </div>

  @if(($view === 'lda' && ! $ldaAvailable) || ($view === 'bertopic' && ! $bertopicAvailable))
    <div class="card" style="margin-bottom:20px; text-align:center; color:#6B7280;">
      Mode {{ strtoupper($view) }} belum memiliki run aktif. Jalankan pipeline untuk algoritma ini terlebih dahulu.
    </div>
  @endif

  @if($datasetVersionMismatch)
    <div class="card" style="margin-bottom:20px; background:#FEF3C7; border-color:#FBBF24; color:#92400E;">
      ⚠ Run LDA dan BERTopic aktif berasal dari versi dataset yang berbeda. Perbandingan di bawah mungkin tidak apple-to-apple.
    </div>
  @endif

  <div class="grid-cards">
    <div class="card">
      <div class="label-upper">Total Ulasan</div>
      <div style="font-size:32px; font-weight:800;">{{ number_format($cards['total_ulasan']) }}</div>
      <div style="font-size:13px; color:#6B7280;">Google Maps Universitas Dinamika</div>
    </div>
    <div class="card">
      <div class="label-upper">Ulasan Berteks</div>
      <div style="font-size:32px; font-weight:800;">{{ number_format($cards['berteks']) }}</div>
      <div style="font-size:13px; color:#6B7280;">{{ number_format($cards['berteks_pct'], 1) }}% dari total, dipakai untuk pemodelan</div>
    </div>
    <div class="card">
      <div class="label-upper">Rata-rata Rating</div>
      <div style="font-size:32px; font-weight:800;">{{ $cards['avg_rating'] !== null ? number_format($cards['avg_rating'], 2) : 'N/A' }} <span style="font-size:18px; color:#D1A200;">★</span></div>
      <div style="font-size:13px; color:#6B7280;">skala 1–5 bintang, baris tanpa rating dikeluarkan</div>
    </div>
    <div class="card">
      <div class="label-upper">{{ $cards['topik_label'] }}</div>
      <div style="font-size:32px; font-weight:800;">{{ $cards['topik_value'] }}</div>
      <div style="font-size:13px; color:#6B7280;">terbentuk dari ulasan berteks</div>
    </div>
  </div>

  <div class="grid-two">
    <div class="card">
      <div style="font-size:15px; font-weight:700; margin-bottom:14px;">Distribusi Rating</div>
      <div style="display:flex; flex-direction:column; gap:10px;">
        @foreach($ratingRows as $row)
          <div style="display:flex; align-items:center; gap:10px;">
            <div style="width:40px; font-size:13px; font-weight:600; text-align:right;">{{ $row['star'] }}★</div>
            <div class="bar-track"><div class="bar-fill" style="background:#475569; width:{{ $row['bar_pct'] }}%;"></div></div>
            <div style="width:120px; font-size:13px; color:#6B7280;">{{ number_format($row['count']) }} ({{ number_format($row['pct'], 1) }}%)</div>
          </div>
        @endforeach
      </div>
    </div>

    <div class="card">
      <div style="font-size:15px; font-weight:700; margin-bottom:14px;">Distribusi Topik</div>
      @if($view === 'compare')
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">
          <div>
            <div style="font-size:12px; font-weight:700; color:#0F766E; margin-bottom:10px;">LDA</div>
            @foreach($ldaTopics as $t)
              <div style="display:flex; align-items:center; gap:8px; margin-bottom:9px;">
                <div class="bar-track" style="height:8px;"><div class="bar-fill" style="height:8px; background:#0F766E; width:{{ $t['share_pct'] }}%;"></div></div>
                <div style="width:40px; font-size:12px; color:#6B7280; text-align:right;" title="Nilai presisi: {{ $t['share_pct'] }}%">{{ number_format($t['share_pct'], 1) }}%</div>
              </div>
            @endforeach
          </div>
          <div>
            <div style="font-size:12px; font-weight:700; color:#B45309; margin-bottom:10px;">BERTopic</div>
            @foreach($bertopicTopics as $t)
              <div style="display:flex; align-items:center; gap:8px; margin-bottom:9px;">
                <div class="bar-track" style="height:8px;"><div class="bar-fill" style="height:8px; background:{{ $t['is_outlier'] ? '#9CA3AF' : '#B45309' }}; width:{{ $t['share_pct'] }}%;"></div></div>
                <div style="width:40px; font-size:12px; color:#6B7280; text-align:right;" title="Nilai presisi: {{ $t['share_pct'] }}%">{{ number_format($t['share_pct'], 1) }}%</div>
              </div>
            @endforeach
          </div>
        </div>
      @else
        @php $singleTopics = $view === 'bertopic' ? $bertopicTopics : $ldaTopics; $singleColor = $view === 'bertopic' ? '#B45309' : '#0F766E'; @endphp
        @foreach($singleTopics as $t)
          <div style="display:flex; align-items:center; gap:10px; margin-bottom:10px;">
            <div class="topic-name" style="width:150px; font-size:13px;" title="{{ $t['label'] }}">{{ $t['label'] }}</div>
            <div class="bar-track"><div class="bar-fill" style="background:{{ $t['is_outlier'] ? '#9CA3AF' : $singleColor }}; width:{{ $t['share_pct'] }}%;"></div></div>
            <div style="width:44px; font-size:13px; color:#6B7280; text-align:right;" title="Nilai presisi: {{ $t['share_pct'] }}%">{{ number_format($t['share_pct'], 1) }}%</div>
          </div>
        @endforeach
      @endif
    </div>
  </div>

  <div class="card" style="margin-bottom:20px;">
    <div style="font-size:15px; font-weight:700; margin-bottom:16px;">Detail Topik</div>

    @php
      $detailSets = $view === 'compare'
        ? [['label' => 'Topik hasil LDA', 'color' => '#0F766E', 'topics' => $ldaTopics], ['label' => 'Topik hasil BERTopic', 'color' => '#B45309', 'topics' => $bertopicTopics]]
        : [['label' => null, 'color' => $view === 'bertopic' ? '#B45309' : '#0F766E', 'topics' => $view === 'bertopic' ? $bertopicTopics : $ldaTopics]];
    @endphp

    @foreach($detailSets as $set)
      @if($set['label'])
        <div style="font-size:13px; font-weight:700; color:{{ $set['color'] }}; margin:16px 0 10px;">{{ $set['label'] }}</div>
      @endif
      <div class="grid-topics">
        @foreach($set['topics'] as $t)
          <div style="border:1px solid #E5E3DD; border-left:4px solid {{ $t['is_outlier'] ? '#9CA3AF' : $set['color'] }}; border-radius:12px; padding:14px; display:flex; flex-direction:column; gap:8px;">
            <div style="display:flex; justify-content:space-between; gap:8px;">
              <div class="topic-name" style="font-size:13px; font-weight:700;" title="{{ $t['label'] }}">{{ $t['label'] }}</div>
              <div class="badge" style="background:#F1F0EC; color:{{ $t['is_outlier'] ? '#6B7280' : $set['color'] }};">{{ number_format($t['share_pct'], 1) }}%</div>
            </div>
            <div style="font-size:12px; color:#6B7280;">{{ implode(' · ', $t['keywords']) }}</div>
            @if($t['sample_text'])
              <div style="font-size:13px; color:#4B5563; font-style:italic; border-left:2px solid #E5E3DD; padding-left:10px;">"{{ $t['sample_text'] }}"</div>
            @endif
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
              @if($t['low_sample'])
                <span class="badge" style="background:#F1F0EC; color:#6B7280;">sampel sedikit</span>
              @endif
              @if($t['is_outlier'])
                <span class="badge" style="background:#F1F0EC; color:#6B7280;">tidak terkelompok — tidak dipaksa masuk topik lain</span>
              @elseif($t['complaint_pct'] !== null)
                <span class="badge" style="background:#FEE2E2; color:#991B1B;">indikator keluhan {{ number_format($t['complaint_pct'], 1) }}%</span>
              @endif
            </div>
          </div>
        @endforeach
      </div>
    @endforeach
  </div>

  <div class="card">
    <div style="font-size:15px; font-weight:700; margin-bottom:16px;">Evaluasi &amp; Perbandingan Model</div>

    @if($comparison)
      @php
        $metricRows = [
          ['label' => 'Coherence (C_v)', 'key' => 'coherence_cv'],
          ['label' => 'Topic Diversity', 'key' => 'topic_diversity'],
          ['label' => 'Outlier Ratio', 'key' => 'outlier_ratio'],
          ['label' => 'Interpretabilitas', 'key' => 'interpretability'],
        ];
      @endphp
      <div style="display:grid; grid-template-columns:1.4fr 1fr 1fr; gap:10px; padding-bottom:10px; border-bottom:1px solid #E5E3DD; margin-bottom:6px;">
        <div class="label-upper">Metrik</div>
        <div class="label-upper" style="color:#0F766E;">LDA</div>
        <div class="label-upper" style="color:#B45309;">BERTopic</div>
      </div>
      @foreach($metricRows as $row)
        @php $m = $comparison[$row['key']]; @endphp
        <div style="display:grid; grid-template-columns:1.4fr 1fr 1fr; gap:10px; padding:4px 0; align-items:center;">
          <div style="font-size:13px;">{{ $row['label'] }}</div>
          <div style="font-size:13px; padding:6px 10px; border-radius:8px; {{ $m['winner'] === 'lda' ? 'background:#CCFBF1;color:#0F766E;font-weight:700;' : '' }}">
            {{ $m['lda'] !== null ? $m['lda'] : '—' }}
          </div>
          <div style="font-size:13px; padding:6px 10px; border-radius:8px; {{ $m['winner'] === 'bertopic' ? 'background:#FEF3C7;color:#B45309;font-weight:700;' : '' }}">
            {{ $m['bertopic'] !== null ? $m['bertopic'] : '—' }}
          </div>
        </div>
        @if($m['winner'] === 'n/a' && $m['reason'])
          <div style="font-size:12px; color:#9CA3AF; margin-bottom:6px;">N/A — {{ $m['reason'] }}</div>
        @elseif($m['winner'] === 'seri')
          <div style="font-size:12px; color:#9CA3AF; margin-bottom:6px;">Seri — selisih di bawah ambang signifikan.</div>
        @endif
      @endforeach
    @elseif($singleRunEvaluation)
      <div class="grid-topics">
        <div class="card" style="padding:14px 16px;">
          <div class="label-upper">Coherence (C_v)</div>
          <div style="font-size:20px; font-weight:800;">{{ $singleRunEvaluation['coherence_cv'] ?? 'N/A' }}</div>
        </div>
        <div class="card" style="padding:14px 16px;">
          <div class="label-upper">Topic Diversity</div>
          <div style="font-size:20px; font-weight:800;">{{ $singleRunEvaluation['topic_diversity'] ?? 'N/A' }}</div>
        </div>
        @if($singleRunEvaluation['algorithm'] === 'bertopic')
          <div class="card" style="padding:14px 16px;">
            <div class="label-upper">Outlier Ratio</div>
            <div style="font-size:20px; font-weight:800;">{{ $singleRunEvaluation['outlier_ratio'] ?? 'N/A' }}</div>
          </div>
        @endif
        <div class="card" style="padding:14px 16px;">
          <div class="label-upper">Interpretabilitas</div>
          <div style="font-size:20px; font-weight:800;">{{ $singleRunEvaluation['interpretability'] ?? 'Belum cukup penilai' }}</div>
        </div>
      </div>
    @else
      <div style="text-align:center; color:#6B7280; padding:24px;">Belum cukup data untuk evaluasi.</div>
    @endif
  </div>
@endif

</div>
</body>
</html>
