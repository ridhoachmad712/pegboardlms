<div id="ai-bulk-panel" class="card mb-3 d-none" aria-live="polite">
    <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
            <span id="ai-bulk-spinner" class="spinner-border spinner-border-sm text-primary" role="status"></span>
            <strong id="ai-bulk-title">{{ $title ?? 'Menilai dengan AI…' }}</strong>
            <span id="ai-bulk-counter" class="badge bg-blue-lt num ms-auto">0 / 0</span>
            <button type="button" id="ai-bulk-stop" class="btn btn-sm">Hentikan</button>
        </div>
        <div class="progress mb-2" style="height:6px"><div id="ai-bulk-bar" class="progress-bar bg-primary" style="width:0%"></div></div>
        <div id="ai-bulk-detail" class="small text-secondary">Mempersiapkan antrean penilaian…</div>
    </div>
</div>
