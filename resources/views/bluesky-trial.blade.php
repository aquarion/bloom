{{-- Trial only (#538). --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bluesky sign-in trial</title>
    <style>
        body { font: 1rem/1.5 system-ui, sans-serif; max-width: 44rem; margin: 2rem auto; padding: 0 1rem; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; background: #eee; color: #111; padding: 1rem; }
        form { display: inline-block; margin: 0 .5rem .5rem 0; }
        input, button { font: inherit; padding: .4rem .6rem; }
    </style>
</head>
<body>
    <h1>Bluesky sign-in trial</h1>
    <p>For testing only. Nothing here changes your connected accounts in Bloom.</p>

    @if (session('result'))
        <h2>Result</h2>
        <pre role="status">{{ session('result') }}</pre>
    @endif

    @foreach ($errors->all() as $error)
        <p role="alert">{{ $error }}</p>
    @endforeach

    <h2>Connect an account</h2>
    <form method="post" action="{{ route('bluesky.trial.start') }}">
        @csrf
        <label>Handle <input name="handle" required placeholder="you.bsky.social" autocapitalize="none" autocomplete="off"></label>
        <button>Connect</button>
    </form>

    <h2>Connected accounts</h2>
    @forelse ($accounts as $account)
        <h3>{{ $account->handle }}</h3>
        <p>Server: {{ $account->pds }}<br>Signs in at: {{ $account->issuer }}</p>
        @foreach (['check' => 'Check reads', 'refresh' => 'Refresh the token'] as $action => $label)
            <form method="post" action="{{ route("bluesky.trial.{$action}", $account->did) }}">
                @csrf
                <button>{{ $label }}</button>
            </form>
        @endforeach
        <form method="post" action="{{ route('bluesky.trial.disconnect', $account->did) }}">
            @csrf
            @method('delete')
            <button>Disconnect</button>
        </form>
    @empty
        <p>None yet.</p>
    @endforelse

    <h2>Permissions asked for</h2>
    <pre>{{ $scope }}</pre>
</body>
</html>
