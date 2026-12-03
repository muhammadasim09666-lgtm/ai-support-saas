<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Access denied — AI Support SaaS</title>
    <style>
        body { margin: 0; font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; }
        .wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1rem; }
        .card { background: #fff; border-radius: .5rem; box-shadow: 0 1px 3px rgba(0,0,0,.1); max-width: 32rem; width: 100%; padding: 2rem; text-align: center; }
        .code { font-size: 3.75rem; font-weight: 700; color: #4f46e5; }
        h1 { font-size: 1.5rem; margin: .75rem 0 0; }
        p { color: #4b5563; font-size: .875rem; }
        a { display: inline-block; margin-top: 1.5rem; background: #4f46e5; color: #fff; text-decoration: none; border-radius: .375rem; padding: .5rem 1rem; font-size: .875rem; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <div class="code">403</div>
            <h1>You don&rsquo;t have access to this</h1>
            <p>This belongs to another organization, or your role doesn&rsquo;t allow it. If you think this is a mistake, ask an admin of your organization.</p>
            <a href="{{ route('dashboard') }}">Back to dashboard</a>
        </div>
    </div>
</body>
</html>
