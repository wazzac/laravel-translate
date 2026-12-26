<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Translations</title>
    <style>
        :root { color-scheme: light dark; --bg: #f5f6f8; --card: #fff; --text: #1d2430; --muted: #5d6779; --line: #d5dae2; --accent: #1f5fbf; --on-accent: #fff; --error: #b3261e; --ok: #1c6b3c; }
        @media (prefers-color-scheme: dark) { :root { --bg: #14171c; --card: #1e232a; --text: #e8ebf0; --muted: #a2acbb; --line: #3a424e; --accent: #8ab4f8; --on-accent: #10151d; --error: #ff9d94; --ok: #83d6a2; } }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 60rem; margin: 0 auto; padding: 1.5rem 1rem 3rem; }
        main.narrow { max-width: 24rem; }
        header { display: flex; justify-content: space-between; align-items: center; gap: 1rem; }
        h1 { font-size: 1.5rem; margin: 0 0 1rem; }
        label { display: block; font-weight: 600; font-size: .875rem; margin-bottom: .25rem; }
        input, select, textarea, button { font: inherit; color: inherit; }
        input:not([type=checkbox]), select, textarea { width: 100%; padding: .5rem .625rem; background: var(--card); border: 1px solid var(--line); border-radius: 6px; }
        textarea { resize: vertical; }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        button { padding: .5rem 1rem; border: 1px solid var(--line); border-radius: 6px; background: var(--card); cursor: pointer; }
        button.primary { background: var(--accent); border-color: var(--accent); color: var(--on-accent); }
        a { color: var(--accent); }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 8px; padding: 1rem; margin-bottom: 1rem; }
        .card > :first-child { margin-top: 0; }
        .filters { display: grid; grid-template-columns: 1fr 14rem auto auto; gap: 1rem; align-items: end; }
        .filters .check { display: flex; gap: .5rem; align-items: center; padding: .5rem 0; margin: 0; font-weight: 400; }
        .field { margin-bottom: 1rem; }
        .phrase { margin: 0 0 .75rem; white-space: pre-wrap; overflow-wrap: anywhere; }
        .actions { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; margin-top: .75rem; }
        .muted { color: var(--muted); font-size: .875rem; }
        .error { color: var(--error); margin: .5rem 0 0; }
        .status { color: var(--ok); }
        nav { display: flex; justify-content: space-between; align-items: center; }
        @media (max-width: 44rem) { .filters { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
@yield('content')
</body>
</html>
