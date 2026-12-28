<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Upload too large</title>
    @if (Vite::isRunningHot() || is_file(public_path('build/manifest.json')))
        @vite('resources/css/app.css')
    @endif
    <style>
        body { margin: 12vh auto; max-width: 34rem; padding: 1.5rem; color: #18342c; font-size: 1rem; line-height: 1.6; }
        h1 { font-size: 1.6rem; font-weight: 700; line-height: 1.25; }
        p { margin: 1rem 0; }
        button { border: 0; border-radius: .5rem; padding: .7rem 1.2rem; background: #18342c; color: white; font: inherit; cursor: pointer; }
    </style>
</head>
<body>
    <main>
        <h1>Upload too large</h1>
        <p>The upload exceeded the server’s size limit. Nothing was saved. Go back and choose a smaller file.</p>
        <button type="button" onclick="history.back()">Go back</button>
    </main>
</body>
</html>
