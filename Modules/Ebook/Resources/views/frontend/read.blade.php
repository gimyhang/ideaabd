<!DOCTYPE html>
<html lang="bn" data-theme="light">
<head>
    @include('ebook::frontend.partials.reader-head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $ebook->title }} | ই-বুক রিডার</title>
</head>
<body class="reader-active" data-reader="{{ $readerType }}">
    @include('ebook::frontend.partials.reader-ui')
    @include('ebook::frontend.partials.reader-scripts', ['kinds' => [$readerType]])
    <script>
        window.ideaReader = new IdeaEpubReader({
            ticket: @json(['url' => $streamUrl, 'key' => $streamKey]),
            version: @json($fileVersion),
            ebookId: {{ (int) $ebook->id }},
            ebookTitle: @json($ebook->title),
            authorName: @json($ebook->author?->name ?: ($ebook->author_name ?: 'আইডিয়া প্রকাশন')),
            csrfToken: @json(csrf_token()),
            progressEndpoint: @json($canSync ? route('ebook.progress', $ebook->id, false) : ''),
            initialCfi: @json($startAt),
            initialPage: {{ (int) $startPage }},
            initialAt: {{ (int) $placeAt }},
            initialBookmarks: @json($bookmarks),
            openMark: @json($openMark),
            userId: {{ (int) auth()->id() }},
            initialHighlights: @json($highlights),
            isSample: @json($isSample),
            canPrint: @json($canPrint),
            printPages: {{ (int) $printPages }},
            watermarkText: @json($watermarkText)
        });
        window.ideaReader.start();
    </script>
    @include('partials.audiobook-dock')
    <script src="{{ \App\Support\AssetBundle::versioned('js/idea-audiobook-engine.js') }}"></script>
    <script>
        // Audiobook for the open book: reads only the text rendered inside the book (EPUB pages / PDF text layer),
        // continues chapter by chapter, and never falls back to site or catalogue text.
        document.addEventListener('DOMContentLoaded', function () {
            const btnAudio = document.getElementById('btn-toggle-audiobook');
            if (!btnAudio) return;
            const A = () => window.IdeaAudiobook;
            const BLOCKS = 'p, blockquote, li, h1, h2, h3, h4, h5, h6';

            // The document inside the book frame (null for PDF or before the book has rendered).
            function bookDoc() {
                const frame = document.querySelector('#epub-viewer iframe');
                try { return frame && frame.contentDocument && frame.contentDocument.body ? frame.contentDocument : null; } catch (e) { return null; }
            }

            function bookSelection() {
                const doc = bookDoc();
                const sel = doc && doc.defaultView ? doc.defaultView.getSelection() : null;
                return sel ? sel.toString().trim() : '';
            }

            // Text of the current chapter, block by block, without scripts, images, watermark or controls.
            function chapterText() {
                const doc = bookDoc();
                if (doc) {
                    const parts = [];
                    doc.body.querySelectorAll(BLOCKS).forEach(function (n) {
                        if (n.querySelector(BLOCKS)) return;
                        const t = A().speakableText(n);
                        if (t) parts.push(t);
                    });
                    return parts.length ? parts.join('। ') : A().speakableText(doc.body);
                }
                const layer = document.querySelector('#pdf-viewer-wrapper .textLayer');
                return layer ? (layer.innerText || '') : '';
            }

            // After a chapter ends, open the next one in the book and keep reading.
            function continueToNextChapter() {
                const reader = window.ideaReader;
                if (!reader || !reader.rendition || !reader.book) return;
                try {
                    const loc = reader.rendition.currentLocation();
                    const section = loc && loc.start ? reader.book.spine.get(loc.start.cfi) : null;
                    const next = section ? section.next() : null;
                    if (!next) { A().showToast('বইয়ের শেষ পর্যন্ত পাঠ সম্পন্ন হয়েছে।', 'fa-solid fa-circle-check text-success'); return; }
                    reader.rendition.once('rendered', function () { setTimeout(startReading, 500); });
                    reader.rendition.display(next.href);
                } catch (e) { /* stay stopped */ }
            }

            function startReading() {
                const text = chapterText();
                if (!text || text.trim().length < 20) {
                    A().showToast('বইয়ের লেখা এখনো লোড হয়নি। একটু পর আবার চেষ্টা করুন।', 'fa-solid fa-triangle-exclamation text-warning');
                    return;
                }
                A().startText(text, null, continueToNextChapter);
            }

            btnAudio.addEventListener('click', function () {
                if (!A()) return;
                if (A().isSpeaking) { A().stop(true); return; }

                const picked = bookSelection();
                if (picked) { A().startText(picked); return; }
                startReading();
            });
        });
    </script>
</body>
</html>
