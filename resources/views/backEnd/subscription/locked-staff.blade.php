<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Store locked</title>
    <style>
        :root { color-scheme: light dark; --bg: #f6f7f8; --text: #1f2933; --muted: #5f6c7b; --line: #c9d1d9; }
        @media (prefers-color-scheme: dark) { :root { --bg: #15191e; --text: #eef1f4; --muted: #a3afbd; --line: #46515e; } }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: var(--text);
               font: 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans Bengali", sans-serif; }
        main { max-width: 32rem; padding: 2rem 1.5rem; text-align: center; }
        h1 { margin: 0 0 .5rem; font-size: 1.5rem; line-height: 1.3; }
        p { margin: 0 0 .5rem; color: var(--muted); }
        button { margin-top: 1rem; padding: .6rem 1.4rem; font: inherit; color: inherit; background: transparent; border: 1px solid var(--line); border-radius: .5rem; cursor: pointer; }
    </style>
</head>
<body>
<main>
    <h1>This store is locked</h1>
    <p>You cannot use the dashboard right now. Please contact your store admin.</p>
    <p lang="bn">ড্যাশবোর্ড এখন বন্ধ আছে। আপনার স্টোর অ্যাডমিনের সাথে যোগাযোগ করুন।</p>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Log out</button>
    </form>
</main>
</body>
</html>
