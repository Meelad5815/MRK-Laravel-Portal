<!doctype html>
<html lang="@yield('html_lang', 'en')" dir="@yield('html_dir', 'ltr')">
<head>
@php
    try {
        $siteSettings = \Illuminate\Support\Facades\Schema::hasTable('site_settings')
            ? \App\Models\SiteSetting::whereIn('key', ['site_name', 'seo_title', 'seo_description', 'tagline'])->pluck('value', 'key')
            : collect();
    } catch (\Throwable $exception) {
        report($exception);
        $siteSettings = collect();
    }
@endphp
<meta charset="utf-8">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="apple-touch-icon" href="{{ asset('images/mrk-digital-logo.svg') }}">
<meta name="theme-color" content="#082b5b">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title',$siteSettings['seo_title'] ?? ($siteSettings['site_name'] ?? 'MRK Digital'))</title>
<meta name="description" content="@yield('description',$siteSettings['seo_description'] ?? 'MRK Digital — professional websites, web applications, automation and digital services.')">
<meta name="robots" content="@yield('robots','index,follow')">
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:type" content="website">
<meta property="og:image" content="{{ asset('images/mrk-digital-logo.svg') }}">
<meta property="og:title" content="@yield('title','MRK Digital')">
<meta property="og:description" content="@yield('description','MRK Digital — professional websites, web applications, automation and digital services.')">
<meta property="og:url" content="{{ url()->current() }}">
<meta name="twitter:card" content="summary">
@if (file_exists(public_path('build/manifest.json')))
@vite(['resources/css/app.css','resources/js/app.js'])
@endif
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'ProfessionalService','name'=>'MRK Digital','description'=>'Professional websites, web applications, automation and digital services.','url'=>url('/')], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'WebSite','name'=>'MRK Digital','url'=>url('/')], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
<style>
@media(min-width:801px){.site-header .nav{align-items:center;gap:18px}.site-header .primary-navigation{display:flex;align-items:center;justify-content:flex-end;gap:clamp(7px,1vw,14px);flex-wrap:wrap;min-width:0}.site-header .primary-navigation>a{font-size:.84rem;white-space:nowrap}.site-header .brand{flex:0 0 auto;font-size:1.15rem}.site-header .brand img{width:48px!important;height:48px!important}}
.site-header .primary-navigation a:focus-visible,.site-header .menu-toggle:focus-visible{outline:3px solid #f4b942;outline-offset:3px;border-radius:6px}
@media(prefers-reduced-motion:reduce){html{scroll-behavior:auto}*,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}}
</style>
</head>
<body>
<header class="site-header"><div class="container nav">
<a class="brand" href="{{ route('home') }}" aria-label="MRK Digital home" style="display:inline-flex;align-items:center;gap:.65rem;text-decoration:none"><img src="{{ asset('images/mrk-digital-logo.svg') }}" alt="MRK Digital &amp; Online Services Center" width="54" height="54" style="display:block;width:54px;height:54px;object-fit:contain"><span><strong style="display:block;line-height:1.1">MRK Digital</strong><small style="display:block;font-size:.68em;letter-spacing:.04em">ONLINE SERVICES CENTER</small></span></a>
<button class="menu-toggle" type="button" aria-controls="primary-navigation" aria-expanded="false">Menu</button>
<nav id="primary-navigation" class="primary-navigation">
<a class="{{ request()->routeIs('home') ? 'active' : '' }}" href="{{ route('home') }}">Home</a>
<a class="{{ request()->routeIs('about') ? 'active' : '' }}" href="{{ route('about') }}">About</a>
<a class="{{ request()->routeIs('services') ? 'active' : '' }}" href="{{ route('services') }}">Services</a>
<a class="{{ request()->routeIs('quran.*') ? 'active' : '' }}" href="{{ route('quran.murajaah') }}">حفظ القرآن</a>
<a class="{{ request()->routeIs('fees.public') ? 'active' : '' }}" href="{{ route('fees.public') }}">Government Fees</a>
<a class="{{ request()->routeIs('tools', 'developer-tools') ? 'active' : '' }}" href="{{ route('tools') }}">Free Tools</a>
@auth
<a class="{{ request()->routeIs('vu-study.*') ? 'active' : '' }}" href="{{ route('vu-study.index') }}">VU Study</a>
<a class="{{ request()->routeIs('cloud.*') ? 'active' : '' }}" href="{{ route('cloud.index') }}">Personal Cloud</a>
<a class="{{ request()->routeIs('fitness.*') ? 'active' : '' }}" href="{{ route('fitness.index') }}">Fitness</a>
@endauth
<a class="{{ request()->routeIs('projects.*') ? 'active' : '' }}" href="{{ route('projects.index') }}">Projects</a>
<a class="{{ request()->routeIs('blog.*') ? 'active' : '' }}" href="{{ route('blog.index') }}">Blog</a>
<a class="{{ request()->routeIs('pages.*') ? 'active' : '' }}" href="{{ route('pages.index') }}">Resources</a>
<a class="{{ request()->routeIs('contact') ? 'active' : '' }}" href="{{ route('contact') }}">Contact</a>
<a class="{{ request()->routeIs('madrasa') ? 'active' : '' }}" href="{{ route('madrasa') }}">مدرسہ پورٹل</a>
@auth
<a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">Dashboard</a>
@if(auth()->user()->is_admin)<a class="{{ request()->routeIs('admin.online-work') ? 'active' : '' }}" href="{{ route('admin.online-work') }}">Online Work Hub</a><a class="{{ request()->routeIs('admin.seller-intelligence') ? 'active' : '' }}" href="{{ route('admin.seller-intelligence') }}">Seller Intelligence</a><a href="{{ route('admin.fees.index') }}">Fee Manager</a><a class="{{ request()->routeIs('admin.birth-certificates.*') ? 'active' : '' }}" href="{{ route('admin.birth-certificates.index') }}">Birth Certificates</a>@endif
<form class="inline-form" method="POST" action="{{ route('logout') }}">@csrf<button class="nav-button" type="submit">Logout</button></form>
@else
<a class="{{ request()->routeIs('login') ? 'active' : '' }}" href="{{ route('login') }}">Login</a>
<a class="nav-cta {{ request()->routeIs('register') ? 'active' : '' }}" href="{{ route('register') }}">Register</a>
@endauth
</nav></div></header>
@if(session('success'))<div class="container"><div class="alert success" role="status">{{ session('success') }}</div></div>@endif
@if(session('error'))<div class="container"><div class="alert error" role="alert">{{ session('error') }}</div></div>@endif
@if($errors->any())<div class="container"><div class="alert error"><strong>Please fix the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>@endif
@yield('content')
<footer><div class="container footer-inner"><span>© {{ date('Y') }} {{ $siteSettings['site_name'] ?? 'MRK Digital' }}</span><span>{{ $siteSettings['tagline'] ?? 'Full Stack Website Developer' }}</span><nav aria-label="Legal links"><a href="{{ route('privacy-policy') }}">Privacy Policy</a><a href="{{ route('terms') }}">Terms of Service</a></nav></div></footer>
</body></html>