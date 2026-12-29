{{--
    iframe memisahkan gaya dokumen dari halaman. Tanpa allow-scripts, isinya tidak bisa menjalankan kode.
    Livewire tidak boleh menyentuhnya, karena tinggi yang dihitung di browser ikut terhapus dan dokumennya terpotong.
    Kalau isi dokumennya berubah, kuncinya ikut berubah sehingga iframe-nya dibuat ulang.
--}}
<iframe
    wire:key="quote-{{ md5($document) }}"
    wire:ignore
    srcdoc="{{ $document }}"
    sandbox="allow-same-origin"
    title="Dokumen penawaran"
    style="display: block; width: 100%; border: 0; background: #fff;"
    onload="const fit = () => { this.style.height = this.contentDocument.body.scrollHeight + 'px' }; fit(); new ResizeObserver(fit).observe(this.contentDocument.body)"
></iframe>
