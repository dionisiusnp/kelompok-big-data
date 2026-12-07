<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Admin Panel — Pipeline Big Data</title>
<style>
  * { box-sizing: border-box; }
  body { margin:0; font-family: system-ui, sans-serif; background:#F6F5F1; color:#1F2421; padding:40px 48px; }
  .card { background:#FFFFFF; border:1px solid #E5E3DD; border-radius:16px; padding:20px 24px; margin-bottom:20px; }
  h2 { font-size:15px; margin:0 0 14px; }
  label { display:block; font-size:13px; font-weight:600; margin-bottom:4px; }
  input, select { padding:8px 10px; border:1px solid #E5E3DD; border-radius:8px; font-size:13px; margin-bottom:10px; width:100%; max-width:260px; }
  button { padding:10px 18px; border:none; border-radius:8px; background:#0F766E; color:#fff; font-weight:700; cursor:pointer; font-size:13px; }
  .flash-success { background:#CCFBF1; color:#0F766E; padding:12px 16px; border-radius:8px; margin-bottom:20px; }
  .flash-error { background:#FEE2E2; color:#991B1B; padding:12px 16px; border-radius:8px; margin-bottom:20px; }
  table { width:100%; border-collapse:collapse; font-size:13px; }
  th, td { text-align:left; padding:8px 6px; border-bottom:1px solid #E5E3DD; }
  .pill { padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; }
  .pill-completed { background:#CCFBF1; color:#0F766E; }
  .pill-failed { background:#FEE2E2; color:#991B1B; }
  .pill-pending, .pill-running { background:#FEF3C7; color:#B45309; }
  .row { display:flex; gap:24px; flex-wrap:wrap; }
  .row > div { flex:1; min-width:220px; }
  .error-text { color:#991B1B; font-size:12px; margin:-6px 0 8px; }
  a.btn-link { color:#6B7280; font-size:13px; }

  .help-fab {
    position:fixed; bottom:28px; right:28px; width:56px; height:56px; border-radius:999px;
    background:#0F766E; color:#fff; font-size:24px; font-weight:800; border:none; cursor:pointer;
    box-shadow:0 4px 14px rgba(0,0,0,0.2); z-index:50;
  }
  .help-overlay {
    display:none; position:fixed; inset:0; background:rgba(31,36,33,0.5); z-index:100;
    align-items:center; justify-content:center; padding:24px;
  }
  .help-overlay.open { display:flex; }
  .help-modal {
    background:#FFFFFF; border-radius:16px; max-width:760px; width:100%; max-height:85vh;
    overflow-y:auto; padding:28px 32px; position:relative;
  }
  .help-modal h2 { font-size:18px; margin:0 0 4px; }
  .help-modal h3 { font-size:14px; margin:20px 0 8px; }
  .help-modal p, .help-modal li { font-size:13px; line-height:1.6; color:#374151; }
  .help-modal ol, .help-modal ul { margin:0 0 12px; padding-left:20px; }
  .help-close {
    position:absolute; top:20px; right:24px; background:none; border:none; font-size:20px;
    color:#6B7280; cursor:pointer; padding:4px;
  }
  .term-table { width:100%; border-collapse:collapse; font-size:12px; margin-bottom:16px; }
  .term-table th, .term-table td { text-align:left; padding:6px 8px; border-bottom:1px solid #E5E3DD; vertical-align:top; }
  .term-table th { color:#8A8578; text-transform:uppercase; font-size:11px; }
  .section-tag { display:inline-block; font-size:11px; font-weight:700; padding:3px 10px; border-radius:999px; margin-bottom:8px; }
  .tag-lda { background:#CCFBF1; color:#0F766E; }
  .tag-bertopic { background:#FEF3C7; color:#B45309; }
</style>
</head>
<body>

<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
  <h1 style="font-size:22px; margin:0;">Admin Panel — Jalankan Pipeline Manual</h1>
  <div>
    <a href="{{ route('admin.pipeline') }}" class="btn-link">Lihat Alur Data →</a>
    &nbsp;|&nbsp;
    <a href="{{ route('dashboard.index') }}" class="btn-link">← Dashboard</a>
    &nbsp;|&nbsp;
    <form method="POST" action="{{ route('logout') }}" style="display:inline;">
      @csrf
      <button type="submit" style="background:#991B1B;">Logout</button>
    </form>
  </div>
</div>

@if(session('success'))
  <div class="flash-success">{{ session('success') }}</div>
@endif
@if(session('error'))
  <div class="flash-error">{{ session('error') }}</div>
@endif
@if($errors->any())
  <div class="flash-error">{{ $errors->first() }}</div>
@endif

<div class="card">
  <h2>Status Data</h2>
  <div class="row">
    <div><strong>{{ number_format($rawCount) }}</strong><br><span style="color:#6B7280; font-size:12px;">Ulasan mentah (reviews_raw)</span></div>
    <div><strong>{{ number_format($cleanCount) }}</strong><br><span style="color:#6B7280; font-size:12px;">Teks bersih usable (reviews_clean)</span></div>
    <div><strong>{{ $latestBatch?->filename ?? '—' }}</strong><br><span style="color:#6B7280; font-size:12px;">Batch import terakhir ({{ $latestBatch?->status ?? '—' }})</span></div>
    <div><strong>{{ $latestDatasetVersion ? '#'.$latestDatasetVersion->id : '—' }}</strong><br><span style="color:#6B7280; font-size:12px;">Versi korpus terakhir ({{ $latestDatasetVersion?->n_lda_docs ?? 0 }} LDA / {{ $latestDatasetVersion?->n_bertopic_docs ?? 0 }} BERTopic dok)</span></div>
  </div>
  <div class="row" style="margin-top:14px;">
    <div><strong style="color:#B45309;">{{ number_format($ratingMismatchEmpty) }}</strong><br><span style="color:#6B7280; font-size:12px;">Rating tinggi (≥4★) tapi teks kosong setelah cleaning</span></div>
    <div><strong style="color:#B45309;">{{ number_format($ratingMismatchShort) }}</strong><br><span style="color:#6B7280; font-size:12px;">Rating tinggi (≥4★) tapi teks ≤2 kata (gak nyambung/minim info)</span></div>
  </div>
</div>

<div class="card">
  <h2>1. Import Dataset</h2>
  <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data">
    @csrf
    <label>File JSON (.json, maks 5MB)</label>
    <input type="file" name="file" required>
    <button type="submit">Import</button>
  </form>
</div>

<div class="card">
  <h2>2. Jalankan Cleaning</h2>
  <p style="font-size:12px; color:#6B7280; margin-top:-6px;">Idempoten — aman diklik berkali-kali, hanya memproses ulasan baru.</p>
  <form method="POST" action="{{ route('cleaning.store') }}">
    @csrf
    <button type="submit">Jalankan Cleaning</button>
  </form>
</div>

<div class="card">
  <h2>3. Bangun Korpus (LDA + BERTopic)</h2>
  <form method="POST" action="{{ route('corpus.store') }}">
    @csrf
    <button type="submit">Bangun Korpus</button>
  </form>
</div>

<div class="card">
  <h2>4. Jalankan Training</h2>
  <p style="font-size:12px; color:#6B7280; margin-top:-6px;">Training berjalan lewat queue — pastikan <code>php artisan queue:work</code> jalan di terminal terpisah.</p>
  <div class="row">
    <div>
      <form method="POST" action="{{ route('topic-runs.store') }}">
        @csrf
        <input type="hidden" name="algorithm" value="lda">
        <label>LDA — Jumlah topik (K)</label>
        <input type="number" name="k" min="2" value="6" required>
        <label>Seed</label>
        <input type="number" name="seed" value="42" required>
        <button type="submit">Jalankan LDA</button>
      </form>
    </div>
    <div>
      <form method="POST" action="{{ route('topic-runs.store') }}">
        @csrf
        <input type="hidden" name="algorithm" value="bertopic">
        <label>BERTopic — Min topic size</label>
        <input type="number" name="min_topic_size" min="2" value="8" required>
        <label>Seed</label>
        <input type="number" name="seed" value="42" required>
        <button type="submit">Jalankan BERTopic</button>
      </form>
    </div>
  </div>
</div>

<div class="card">
  <h2>Riwayat Run (10 terakhir)</h2>
  <table>
    <thead>
      <tr><th>#</th><th>Algoritma</th><th>Status</th><th>Aktif</th><th>Jumlah topik</th></tr>
    </thead>
    <tbody>
      @forelse($runs as $run)
        <tr>
          <td>{{ $run->id }}</td>
          <td>{{ strtoupper($run->algorithm) }}</td>
          <td><span class="pill pill-{{ $run->status }}">{{ $run->status }}</span></td>
          <td>{{ $run->is_active ? '✓' : '—' }}</td>
          <td>{{ $run->topics->count() }}</td>
        </tr>
      @empty
        <tr><td colspan="5" style="color:#6B7280;">Belum ada run.</td></tr>
      @endforelse
    </tbody>
  </table>
</div>

<div class="card">
  <h2>5. Ubah Nama Topik (run aktif)</h2>
  @php $activeRuns = $runs->filter(fn($r) => $r->is_active); @endphp
  @forelse($activeRuns as $run)
    <div style="margin-bottom:14px;">
      <div style="font-size:12px; font-weight:700; color:#8A8578; text-transform:uppercase; margin-bottom:6px;">{{ strtoupper($run->algorithm) }} (run #{{ $run->id }})</div>
      <table>
        <thead><tr><th>Topik</th><th>Nama saat ini</th><th>%</th><th>Nama baru</th></tr></thead>
        <tbody>
          @foreach($run->topics as $t)
            <tr>
              <td>{{ $t->topic_no === -1 ? 'Outlier' : $t->topic_no }}</td>
              <td>{{ $t->label ?? '(tanpa nama)' }}</td>
              <td>{{ $t->share_pct }}%</td>
              <td>
                <form method="POST" action="{{ route('topics.update', $t) }}" style="display:flex; gap:6px;">
                  @csrf
                  @method('PATCH')
                  <input type="text" name="label" value="{{ $t->label }}" maxlength="80" required style="margin-bottom:0;">
                  <button type="submit" style="padding:8px 10px;">Simpan</button>
                </form>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @empty
    <p style="color:#6B7280; font-size:13px;">Belum ada run aktif.</p>
  @endforelse
</div>

<button type="button" class="help-fab" onclick="document.getElementById('help-overlay').classList.add('open')" title="Panduan metode LDA & BERTopic">?</button>

<div class="help-overlay" id="help-overlay">
  <div class="help-modal">
    <button type="button" class="help-close" onclick="document.getElementById('help-overlay').classList.remove('open')">✕</button>
    <h2>Panduan: Cara Kerja LDA & BERTopic</h2>
    <p style="color:#6B7280;">Urutan langkah tiap metode di proyek ini, plus istilah-istilah teknisnya — biar bukan cuma klik tombol tanpa ngerti apa yang terjadi.</p>

    <span class="section-tag tag-lda">METODE 1</span>
    <h3>LDA (Latent Dirichlet Allocation)</h3>
    <p>LDA itu metode <strong>probabilistik</strong>: setiap dokumen dianggap campuran dari beberapa topik, dan setiap topik dianggap sebaran probabilitas atas kata-kata. LDA bekerja di level <strong>kata</strong> (bag-of-words), tidak paham urutan kalimat atau makna — cuma pola kemunculan kata bersama.</p>
    <ol>
      <li><strong>Tokenisasi</strong> — teks dipecah jadi kata-kata (token).</li>
      <li><strong>Buang stopword</strong> — kata umum yang tidak membedakan topik dibuang: stopword umum ("yang", "dan", "di", "untuk") dan stopword domain ("kampus", "universitas", "dinamika" — pasti muncul di hampir semua ulasan, jadi tidak informatif).</li>
      <li><strong>Buang token pendek</strong> — kata &lt;3 huruf dibuang (biasanya typo atau partikel tak bermakna).</li>
      <li><strong>Bangun Dictionary & BoW</strong> — <em>Dictionary</em> adalah daftar semua kata unik di seluruh korpus. <em>BoW (Bag-of-Words)</em> mengubah tiap dokumen jadi hitungan kemunculan tiap kata (urutan kalimat diabaikan).</li>
      <li><strong>Tentukan K (jumlah topik)</strong> — beda dari BERTopic, LDA <u>wajib</u> diberi tahu mau berapa topik sebelum training. Proyek ini mencari K terbaik dengan mencoba K=3 sampai K=10, lalu pilih berdasar skor Coherence tertinggi (lihat fitur "Uji K" di parameter training).</li>
      <li><strong>Training</strong> — algoritma menebak-nebak berulang kali: "kata ini kemungkinan besar dari topik mana" dan "dokumen ini campuran topik apa saja", sampai hasilnya stabil.</li>
      <li><strong>Assignment</strong> — tiap dokumen dapat skor probabilitas untuk <em>semua</em> topik; topik dengan skor tertinggi (disebut <em>argmax</em>) jadi "topik utama" dokumen itu. <strong>Semua dokumen pasti dapat topik</strong> — LDA tidak punya konsep outlier.</li>
      <li><strong>Kata kunci topik</strong> — 10 kata dengan probabilitas tertinggi di tiap topik ditampilkan sebagai "keywords".</li>
    </ol>

    <table class="term-table">
      <thead><tr><th>Istilah</th><th>Arti</th></tr></thead>
      <tbody>
        <tr><td>Dictionary</td><td>Daftar semua kata unik di seluruh korpus.</td></tr>
        <tr><td>BoW (Bag-of-Words)</td><td>Representasi dokumen sebagai hitungan kata, urutan kalimat diabaikan.</td></tr>
        <tr><td>K</td><td>Jumlah topik yang ditentukan di awal — LDA butuh ini ditebak/diuji manual.</td></tr>
        <tr><td>Alpha</td><td>Parameter "prior" yang mengatur asumsi awal: apakah tiap dokumen cenderung fokus 1 topik atau campur banyak topik. <code>auto</code> = dipelajari otomatis dari data.</td></tr>
        <tr><td>Eta</td><td>Parameter "prior" serupa alpha, tapi untuk sebaran kata dalam tiap topik.</td></tr>
        <tr><td>Passes</td><td>Berapa kali algoritma "membaca ulang" seluruh korpus saat training (mirip epoch di machine learning).</td></tr>
        <tr><td>Seed</td><td>Angka acak awal — dengan seed sama, hasil training akan identik (reproducible).</td></tr>
        <tr><td>Coherence (C_v)</td><td>Skor seberapa "masuk akal" kata-kata dalam satu topik kalau dibaca bersamaan. Makin tinggi makin bagus.</td></tr>
        <tr><td>Topic Diversity</td><td>Seberapa berbeda kata kunci antar topik. Rendah = banyak topik pakai kata yang sama (kurang terpisah).</td></tr>
        <tr><td>share_pct</td><td>Persentase dokumen yang topik utamanya adalah topik tersebut.</td></tr>
      </tbody>
    </table>

    <span class="section-tag tag-bertopic">METODE 2</span>
    <h3>BERTopic</h3>
    <p>BERTopic bekerja di level <strong>makna kalimat</strong> (bukan cuma kata), pakai model AI bahasa, lalu mengelompokkan dokumen yang maknanya mirip. Jumlah topik <strong>tidak perlu ditentukan di awal</strong> — muncul otomatis dari hasil clustering.</p>
    <ol>
      <li><strong>Embedding</strong> — tiap ulasan (teks utuh, belum dipotong tanda baca) diubah jadi <em>vektor angka</em> (ratusan dimensi) pakai model <em>sentence-transformer</em> multibahasa. Kalimat yang maknanya mirip akan punya vektor yang "berdekatan" secara matematis, walau kata-katanya beda.</li>
      <li><strong>UMAP (reduksi dimensi)</strong> — vektor embedding tadi terlalu banyak dimensi buat dikelompokkan langsung. UMAP memampatkannya jadi beberapa dimensi saja, sambil berusaha menjaga mana dokumen yang "dekat" dan "jauh" maknanya.</li>
      <li><strong>HDBSCAN (clustering)</strong> — mengelompokkan dokumen yang rapat/berdekatan jadi satu klaster (= satu topik). Beda dari LDA: dokumen yang tidak cukup dekat ke klaster manapun <strong>tidak dipaksa masuk topik</strong> — dia ditandai <em>outlier</em> (topic_no = -1).</li>
      <li><strong>min_topic_size</strong> — syarat jumlah dokumen minimum supaya sekelompok dokumen dianggap topik yang sah. Klaster lebih kecil dari ini tidak dianggap topik.</li>
      <li><strong>c-TF-IDF (kata kunci topik)</strong> — dari tiap klaster, dicari kata yang paling "khas"/sering muncul di klaster itu dibanding klaster lain. Itu yang jadi "keywords" topik. Proyek ini juga membuang stopword Indonesia di langkah ini supaya kata kunci tidak kecampur "dan", "yang", "di", dll.</li>
    </ol>

    <table class="term-table">
      <thead><tr><th>Istilah</th><th>Arti</th></tr></thead>
      <tbody>
        <tr><td>Embedding</td><td>Representasi teks sebagai vektor angka yang menangkap makna, bukan sekadar kata.</td></tr>
        <tr><td>Sentence-transformer</td><td>Model AI yang sudah dilatih mengubah kalimat jadi embedding.</td></tr>
        <tr><td>UMAP</td><td>Teknik mengurangi jumlah dimensi vektor embedding, sambil menjaga struktur "dekat-jauh" makna.</td></tr>
        <tr><td>HDBSCAN</td><td>Algoritma clustering berbasis kepadatan — tidak butuh jumlah klaster ditentukan di awal (beda dari LDA yang butuh K).</td></tr>
        <tr><td>min_topic_size</td><td>Ambang minimum ukuran klaster supaya dianggap topik yang sah.</td></tr>
        <tr><td>Outlier / topik -1</td><td>Dokumen yang tidak cukup mirip dokumen lain manapun — dibiarkan di luar topik manapun, bukan dipaksa masuk.</td></tr>
        <tr><td>c-TF-IDF</td><td>Cara menghitung kata paling representatif untuk tiap klaster (versi TF-IDF yang dihitung per-klaster, bukan per-dokumen).</td></tr>
        <tr><td>outlier_ratio</td><td>Persentase dokumen yang jadi outlier dari total dokumen.</td></tr>
      </tbody>
    </table>

    <h3>Ringkasan Perbedaan</h3>
    <table class="term-table">
      <thead><tr><th></th><th>LDA</th><th>BERTopic</th></tr></thead>
      <tbody>
        <tr><td>Basis</td><td>Kata (Bag-of-Words)</td><td>Makna kalimat (embedding)</td></tr>
        <tr><td>Jumlah topik</td><td>Harus ditentukan (K) di awal</td><td>Muncul otomatis dari clustering</td></tr>
        <tr><td>Dokumen tanpa topik jelas</td><td>Tetap dipaksa masuk topik terdekat</td><td>Ditandai outlier (-1), tidak dipaksa</td></tr>
        <tr><td>Cocok untuk</td><td>Korpus lebih besar, pola kata eksplisit</td><td>Korpus kecil-menengah, makna implisit/parafrase</td></tr>
      </tbody>
    </table>
  </div>
</div>

</body>
</html>
