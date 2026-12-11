@props(['accept' => '.pdf,.doc,.docx', 'required' => false, 'id' => 'file'])

<div class="document-upload" data-document-upload>
    <div class="document-upload-zone">
        <input type="file" id="{{ $id }}" name="file" accept="{{ $accept }}" @required($required)
            aria-label="Pilih atau seret dokumen" aria-describedby="{{ $id }}-help {{ $id }}-status">
        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
            <path d="M12 16V4m-5 5 5-5 5 5M4 15v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4" />
        </svg>
        <strong>Seret dan lepas dokumen di sini</strong>
        <span>atau klik untuk memilih file</span>
        <small id="{{ $id }}-help">Format diizinkan: {{ $accept === '.pdf' ? 'PDF' : 'PDF, DOC, DOCX' }}. Maksimal 15 MB.</small>
    </div>
    <div class="document-upload-selection">
        <p id="{{ $id }}-status" role="status" aria-live="polite">Belum ada file dipilih.</p>
        <button type="button" class="btn btn-secondary" data-upload-clear hidden>Hapus pilihan</button>
    </div>
</div>

@once
    <style>
        .page-container { max-width: 1400px; }
        .document-form-card { width: 100%; max-width: none; box-sizing: border-box; }
        .document-upload { min-width: 0; }
        .document-upload-zone {
            position: relative; display: flex; flex-direction: column; align-items: center;
            justify-content: center; gap: 10px; min-height: 220px; padding: 28px 20px;
            box-sizing: border-box; border: 2px dashed #79aaa5; border-radius: 12px;
            background: #f0fdfa; color: #115e59; text-align: center;
            transition: background .15s, border-color .15s;
        }
        .document-upload-zone input {
            position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer;
        }
        .document-upload-zone:hover, .document-upload-zone:focus-within,
        .document-upload-zone.is-dragging { background: #ccfbf1; border-color: #0f766e; }
        .document-upload-zone:focus-within { outline: 3px solid #0f766e; outline-offset: 3px; }
        .document-upload-zone strong { font-size: 1.1rem; }
        .document-upload-zone small { color: #475569; font-size: .875rem; }
        .document-upload-selection { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 12px; }
        .document-upload-selection p { flex: 1; min-width: 0; margin: 0; overflow-wrap: anywhere; color: #475569; }
        .document-upload-selection [hidden] { display: none; }
        .document-upload.has-error .document-upload-zone { border-color: #dc2626; background: #fff7f7; }
        .document-upload.has-error [role="status"] { color: #b91c1c; }
        @media (max-width: 640px) { .document-upload-zone { min-height: 190px; padding: 24px 14px; } }
    </style>
    @push('scripts')
        <script>
            document.querySelectorAll('[data-document-upload]').forEach(upload => {
                const input = upload.querySelector('input');
                const zone = upload.querySelector('.document-upload-zone');
                const status = upload.querySelector('[role="status"]');
                const clear = upload.querySelector('[data-upload-clear]');
                const extensions = input.accept.split(',');
                let dragDepth = 0;

                function reset() {
                    input.value = '';
                    input.setCustomValidity('');
                    input.removeAttribute('aria-invalid');
                    upload.classList.remove('has-error');
                    status.textContent = 'Belum ada file dipilih.';
                    clear.hidden = true;
                }

                function select(files, dropped = false) {
                    const file = files[0];
                    let error = '';
                    if (files.length > 1) error = 'Pilih satu dokumen saja.';
                    else if (file && !extensions.some(extension => file.name.toLowerCase().endsWith(extension)))
                        error = 'Format file tidak diizinkan. Pilih ' + extensions.join(', ') + '.';
                    else if (file && file.size > 15 * 1024 * 1024) error = 'Ukuran dokumen maksimal 15 MB.';
                    if (error) {
                        reset();
                        input.setCustomValidity(error);
                        input.setAttribute('aria-invalid', 'true');
                        upload.classList.add('has-error');
                        status.textContent = error;
                        clear.hidden = false;
                        return;
                    }
                    if (!file) { reset(); return; }
                    if (dropped) input.files = files;
                    input.setCustomValidity('');
                    input.removeAttribute('aria-invalid');
                    upload.classList.remove('has-error');
                    status.textContent = file.name + ' (' + (file.size / 1024 / 1024).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' MB) — siap diunggah saat disimpan.';
                    clear.hidden = false;
                }

                input.addEventListener('change', () => select(input.files));
                clear.addEventListener('click', () => { reset(); input.focus(); });
                input.form?.addEventListener('reset', reset);
                zone.addEventListener('dragenter', event => {
                    event.preventDefault(); dragDepth++; zone.classList.add('is-dragging');
                });
                zone.addEventListener('dragover', event => {
                    event.preventDefault(); event.dataTransfer.dropEffect = 'copy';
                });
                zone.addEventListener('dragleave', () => {
                    if (--dragDepth <= 0) { dragDepth = 0; zone.classList.remove('is-dragging'); }
                });
                zone.addEventListener('drop', event => {
                    event.preventDefault(); dragDepth = 0; zone.classList.remove('is-dragging');
                    select(event.dataTransfer.files, true);
                });
            });
        </script>
    @endpush
@endonce
