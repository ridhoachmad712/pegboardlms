{{-- Modal preview berkas (PDF inline / Office via viewer) — listener terpusat di lms.js --}}
<div class="modal modal-blur fade" id="modal-preview" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-truncate" id="preview-title">{{ $defaultTitle ?? 'Preview Berkas' }}</h5>
                <a href="#" id="preview-download" class="btn btn-sm ms-auto"><i class="ti ti-download me-1"></i>Unduh</a>
                <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-0" style="height:80vh">
                <iframe id="preview-frame" src="" title="{{ $defaultTitle ?? 'Preview Berkas' }}" style="width:100%;height:100%;border:0"></iframe>
            </div>
        </div>
    </div>
</div>
