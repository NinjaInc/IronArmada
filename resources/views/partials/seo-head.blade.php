@php
    $seoBase = \OGame\Http\Controllers\SeoController::canonicalBase(request());
    $seoUrl = $seoBase . '/' . ltrim(request()->path(), '/');
    $seoUrl = rtrim($seoUrl, '/') === $seoBase ? $seoBase . '/' : $seoUrl;
    $seoTitle = trim($__env->yieldContent('seo_title')) ?: __('t_external.seo.title');
    $seoDescription = trim($__env->yieldContent('seo_description')) ?: __('t_external.home.hero_text');
    $seoImage = $seoBase . '/img/iron-armada/og-image.jpg';
@endphp
<meta name="Description" content="{{ $seoDescription }}"/>
<meta name="robots" content="index,follow"/>
<title>{{ $seoTitle }}</title>
<link rel="canonical" href="{{ $seoUrl }}"/>
<meta property="og:type" content="website"/>
<meta property="og:site_name" content="Iron Armada"/>
<meta property="og:title" content="{{ $seoTitle }}"/>
<meta property="og:description" content="{{ $seoDescription }}"/>
<meta property="og:url" content="{{ $seoUrl }}"/>
<meta property="og:image" content="{{ $seoImage }}"/>
<meta property="og:image:width" content="1200"/>
<meta property="og:image:height" content="630"/>
<meta property="og:image:alt" content="{{ __('t_external.seo.og_image_alt') }}"/>
<meta name="twitter:card" content="summary_large_image"/>
<meta name="twitter:title" content="{{ $seoTitle }}"/>
<meta name="twitter:description" content="{{ $seoDescription }}"/>
<meta name="twitter:image" content="{{ $seoImage }}"/>
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'VideoGame',
    'name' => 'Iron Armada',
    'url' => $seoBase . '/',
    'description' => $seoDescription,
    'image' => $seoImage,
    'genre' => ['Strategy', 'Science fiction'],
    'gamePlatform' => 'Web browser',
    'applicationCategory' => 'Game',
    'publisher' => ['@type' => 'Organization', 'name' => 'Archon Tech'],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}
</script>
