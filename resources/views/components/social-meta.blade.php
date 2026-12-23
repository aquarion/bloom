@php
    $title = config('app.name', 'Bloom').': social media without the scroll';
    $description = 'Your Mastodon and Bluesky timelines, played full-screen, one post at a time.';
@endphp
<meta name="description" content="{{ $description }}" />
<meta property="og:type" content="website" />
<meta property="og:site_name" content="{{ config('app.name', 'Bloom') }}" />
<meta property="og:title" content="{{ $title }}" />
<meta property="og:description" content="{{ $description }}" />
<meta property="og:image" content="{{ asset('social-card.png') }}" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />
<meta property="og:image:alt" content="The Bloom logo above the words: Social media. Without the scroll." />
<meta name="twitter:card" content="summary_large_image" />
