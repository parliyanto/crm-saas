{{-- iframe memisahkan gaya dokumen dari halaman. Tanpa allow-scripts, isinya tidak bisa menjalankan kode. --}}
<iframe
    srcdoc="{{ $document }}"
    sandbox="allow-same-origin"
    title="Dokumen penawaran"
    style="display: block; width: 100%; border: 0; background: #fff;"
    onload="const fit = () => { this.style.height = this.contentDocument.body.scrollHeight + 'px' }; fit(); new ResizeObserver(fit).observe(this.contentDocument.body)"
></iframe>
