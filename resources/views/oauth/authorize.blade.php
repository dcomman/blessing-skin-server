<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Authorization Request - {{ option('site_name') }}</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
           background: #f5f7fa; color: #2d3748; margin: 0; display: flex; align-items: center;
           justify-content: center; min-height: 100vh; }
    .card { background: #fff; border-radius: 8px; box-shadow: 0 4px 16px rgba(0,0,0,.08);
            max-width: 460px; width: 92%; padding: 28px 30px; }
    h1 { font-size: 18px; margin: 0 0 6px; }
    p { font-size: 14px; line-height: 1.6; color: #4a5568; margin: 8px 0; }
    ul { font-size: 14px; color: #4a5568; margin: 10px 0 18px; padding-left: 20px; }
    .actions { display: flex; gap: 10px; margin-top: 20px; }
    button { flex: 1; font-size: 14px; padding: 10px 16px; border-radius: 6px; border: 1px solid transparent;
             cursor: pointer; }
    .approve { background: #3182ce; color: #fff; }
    .deny { background: #fff; color: #4a5568; border-color: #cbd5e0; }
    .muted { font-size: 12px; color: #a0aec0; margin-top: 14px; }
  </style>
</head>
<body>
  <div class="card">
    <h1>{{ $client->name }}</h1>
    <p>is requesting permission to access your account.</p>
    @if (! empty($scopes))
      <ul>
        @foreach ($scopes as $scope)
          <li>{{ $scope->description }}</li>
        @endforeach
      </ul>
    @endif
    <p class="muted">{{ $user->nickname ?: $user->email }}</p>
    <div class="actions">
      <form method="post" action="{{ url('/oauth/authorize') }}">
        @csrf
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <button type="submit" class="approve">Authorize</button>
      </form>
      <form method="post" action="{{ url('/oauth/authorize') }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <button type="submit" class="deny">Cancel</button>
      </form>
    </div>
  </div>
</body>
</html>
