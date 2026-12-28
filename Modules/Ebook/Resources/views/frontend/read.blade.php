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
    <script src="{{ \App\Support\AssetBundle::versioned('js/ebook-listen.js') }}"></script>
    <script>IdeaEbookListen(window.ideaReader, document.getElementById('btn-toggle-audiobook'));</script>
</body>
</html>
