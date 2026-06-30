<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — Now-Playing cloud</title>
    <style>
        :root { color-scheme: dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center;
            background: #0b0d12; color: #e7e9ee; font: 15px/1.5 system-ui, sans-serif; }
        form { width: min(340px, 90vw); background: #151922; border: 1px solid #232a36;
            border-radius: 14px; padding: 28px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        p.sub { margin: 0 0 20px; color: #8b93a4; font-size: 13px; }
        label { display: block; font-size: 12px; color: #8b93a4; margin: 14px 0 5px; }
        input[type=email], input[type=password] { width: 100%; box-sizing: border-box;
            padding: 10px 12px; border-radius: 8px; border: 1px solid #2a3340;
            background: #0e1117; color: #e7e9ee; font-size: 14px; }
        .remember { display: flex; align-items: center; gap: 7px; margin-top: 14px; font-size: 13px; color: #b6bdca; }
        button { width: 100%; margin-top: 20px; padding: 11px; border: 0; border-radius: 8px;
            background: #3b82f6; color: #fff; font-size: 14px; font-weight: 600; cursor: pointer; }
        button:hover { background: #2f74e6; }
        .error { background: #2a1416; border: 1px solid #5b1f23; color: #f7a7ab;
            padding: 9px 12px; border-radius: 8px; font-size: 13px; margin-bottom: 6px; }
    </style>
</head>
<body>
    <form method="POST" action="/login">
        @csrf
        <h1>Now-Playing cloud</h1>
        <p class="sub">Operator dashboard</p>

        @error('email')<div class="error">{{ $message }}</div>@enderror

        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" autofocus required>

        <label for="password">Password</label>
        <input id="password" type="password" name="password" required>

        <label class="remember"><input type="checkbox" name="remember"> Remember me</label>

        <button type="submit">Sign in</button>
    </form>
</body>
</html>
