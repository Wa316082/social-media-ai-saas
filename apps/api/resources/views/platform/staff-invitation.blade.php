<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Accept Staff Invitation</title>
<style>
body{background:#f4f6fb;font-family:system-ui,Arial,sans-serif;color:#172238;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}
main{background:white;width:min(440px,calc(100vw - 40px));padding:32px;border-radius:14px;box-shadow:0 15px 45px #101d3420}
label{display:block;font-weight:600;margin-top:16px;font-size:14px}input{box-sizing:border-box;width:100%;padding:12px;border:1px solid #ccd5e1;border-radius:8px;margin-top:5px}button{background:#4f46e5;color:white;border:0;padding:12px 18px;border-radius:8px;width:100%;font-weight:600;margin-top:20px;cursor:pointer}
.error{color:#b91c1c;font-size:13px}
</style>
</head>
<body><main>
<h2>Activate your staff account</h2>
<p>For <strong>{{ $email }}</strong></p>
<p>Choose a strong password. This invitation can be used only once.</p>
<form method="POST" action="{{ $url }}">
@csrf
<label for="password">Password</label><input type="password" id="password" name="password" autocomplete="new-password" required minlength="12">
<label for="password_confirmation">Confirm password</label><input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required minlength="12">
@error('password') <p class="error">{{ $message }}</p> @enderror
<button type="submit">Activate account</button>
</form>
</main></body>
</html>
