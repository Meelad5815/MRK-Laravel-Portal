@extends('layouts.app')
@section('title','MRK Seller Intelligence | MRK Digital')
@section('robots','noindex,nofollow')
@section('content')
<section class="page-hero"><div class="container narrow">
<span class="eyebrow">MRK DIGITAL · RESEARCH WORKSPACE</span>
<h1>MRK Seller Intelligence</h1>
<p>Product discovery and marketplace research tools for your Daraz and e-commerce workflow.</p>
</div></section>
<section class="section"><div class="container">
<div class="table-card" style="padding:clamp(1.25rem,3vw,2rem);max-width:900px;margin:0 auto">
<div class="eyebrow">CONNECTED APPLICATION</div>
<h2>Open Seller Intelligence Workspace</h2>
<p>The research application runs securely on its dedicated application host. Open it to access the product research workspace.</p>
<div class="stats" style="margin:1.5rem 0">
<div><span>Product discovery</span><strong>Product Hunter</strong></div>
<div><span>Market analysis</span><strong>Competitor Research</strong></div>
<div><span>Tracking</span><strong>Rank Finder</strong></div>
<div><span>Planning</span><strong>Profit Calculator</strong></div>
</div>
<div class="actions">
<a class="button primary" href="https://mrk-seller-intelligence.vercel.app/" target="_blank" rel="noopener noreferrer">Open Seller Intelligence ↗</a>
<a class="button secondary" href="{{ route('dashboard') }}">Back to Dashboard</a>
</div>
<div class="alert" style="margin-top:1.5rem">
<strong>Sign-in note:</strong> Your MRK Laravel account protects this portal page. Seller Intelligence currently uses its own Supabase sign-in, so you may need to sign in separately inside the research application. The two accounts are not yet connected through single sign-on.
</div>
<p class="muted" style="margin-top:1rem">Market figures and opportunity scores should be treated as estimates unless the source and collection method are explicitly verified. Do not treat sample/demo values as actual Daraz sales.</p>
</div></div></section>
@endsection
