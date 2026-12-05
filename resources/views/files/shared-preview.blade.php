<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>{{ $file->display_name }} · Airmius</title>
    <style>
        :root { color-scheme: dark; font-family: Inter, ui-sans-serif, system-ui, sans-serif; background: #07111b; color: #f8fafc; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: radial-gradient(circle at top, #15324a 0, #07111b 48%); }
        main { width: min(1120px, calc(100% - 32px)); margin: 0 auto; padding: 32px 0 48px; }
        header, .preview, .fallback { border: 1px solid #2b4d69; border-radius: 20px; background: rgba(15, 35, 51, .94); box-shadow: 0 20px 50px rgba(0,0,0,.24); }
        header { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 22px; margin-bottom: 20px; }
        .eyebrow { margin: 0 0 6px; color: #60a5fa; font-size: .78rem; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
        h1 { margin: 0; font-size: clamp(1.15rem, 3vw, 1.65rem); overflow-wrap: anywhere; }
        .meta { margin: 8px 0 0; color: #a9bac8; font-size: .9rem; }
        .download { display: inline-flex; min-height: 46px; align-items: center; justify-content: center; gap: 9px; border-radius: 12px; padding: 0 18px; background: #60a5fa; color: #07111b; font-weight: 800; text-decoration: none; white-space: nowrap; }
        .download:hover { background: #93c5fd; }
        .preview { min-height: 62vh; display: grid; place-items: center; padding: 20px; overflow: hidden; }
        .preview img, .preview video { display: block; max-width: 100%; max-height: 72vh; border-radius: 12px; object-fit: contain; }
        .preview iframe { width: 100%; height: 72vh; border: 0; border-radius: 12px; background: white; }
        .preview audio { width: min(680px, 100%); }
        .fallback { padding: 48px 24px; text-align: center; }
        .fallback strong { display: block; margin-bottom: 10px; font-size: 1.2rem; }
        .fallback p { color: #a9bac8; }
        footer { padding-top: 18px; color: #8498a8; font-size: .8rem; text-align: center; }
        @media (max-width: 640px) { header { align-items: stretch; flex-direction: column; } .download { width: 100%; } .preview { min-height: 52vh; padding: 10px; } }
    </style>
</head>
<body>
<main>
    <header>
        <div>
            <p class="eyebrow">Öffentlich geteilte Datei</p>
            <h1>{{ $file->display_name }}</h1>
            <p class="meta">
                {{ $file->type ?: 'Datei' }} · {{ number_format(max(0, (int) $file->size) / 1024, 1, ',', '.') }} KB
                @if($expiresAt)
                    · verfügbar bis {{ $expiresAt->timezone('Europe/Paris')->format('d.m.Y, H:i') }} Uhr
                @endif
            </p>
        </div>
        <a class="download" href="{{ $downloadUrl }}" download>↓ Datei herunterladen</a>
    </header>

    @if($previewKind)
        <section class="preview" aria-label="Dateivorschau">
            @if($previewKind === 'image')
                <img src="{{ $contentUrl }}" alt="{{ $file->display_name }}">
            @elseif($previewKind === 'video')
                <video src="{{ $contentUrl }}" controls playsinline></video>
            @elseif($previewKind === 'audio')
                <audio src="{{ $contentUrl }}" controls></audio>
            @else
                <iframe src="{{ $contentUrl }}" title="Vorschau von {{ $file->display_name }}"></iframe>
            @endif
        </section>
    @else
        <section class="fallback">
            <strong>Für diesen Dateityp ist keine Browser-Vorschau verfügbar.</strong>
            <p>Die Datei wird nicht automatisch heruntergeladen. Nutze den Download-Button, wenn du sie öffnen möchtest.</p>
            <a class="download" href="{{ $downloadUrl }}" download>↓ Datei herunterladen</a>
        </section>
    @endif

    <footer>Der Link kann vom Eigentümer widerrufen werden. Lade nur Dateien herunter, denen du vertraust.</footer>
</main>
</body>
</html>
