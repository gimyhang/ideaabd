{{-- Scripts of the reader, all from our own server so a kept book opens without a connection. $kinds: which book types this page may open. --}}
@php $av = fn (string $f) => \App\Support\AssetBundle::versioned($f); @endphp
<script src="{{ $av('vendor/bootstrap-5.3.0/bootstrap.bundle.min.js') }}"></script>
@if(in_array('epub', $kinds))
<script src="{{ $av('vendor/reader/jszip.min.js') }}"></script>
<script src="{{ $av('vendor/reader/epub.min.js') }}"></script>
@endif
@if(in_array('pdf', $kinds))
<script src="{{ $av('vendor/reader/pdf.min.js') }}" data-asset="{{ $av('vendor/reader/pdf.worker.min.js') }}" id="pdfLib"></script>
@endif
<script src="{{ $av('js/ebook-vault.js') }}"></script>
<script src="{{ $av('js/ebook-print.js') }}"></script>
<script src="{{ $av('js/idea-epub-reader-engine.js') }}"></script>
<script src="{{ $av('js/ebook-nav.js') }}"></script>
<script src="{{ $av('js/ebook-highlights.js') }}"></script>
<script src="{{ $av('js/ebook-bookmarks.js') }}"></script>
<script src="{{ $av('js/ebook-shelf.js') }}"></script>
