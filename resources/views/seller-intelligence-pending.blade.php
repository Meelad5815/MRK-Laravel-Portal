@extends('layouts.app')
@section('title','Seller Intelligence Setup | MRK Digital')
@section('robots','noindex,nofollow')
@section('content')
<section class="page-hero"><div class="container narrow">
<span class="eyebrow">MRK DIGITAL · LARAVEL MIGRATION</span>
<h1>MRK Seller Intelligence</h1>
<p>The native Laravel workspace has been deployed, but its new database tables are not available yet.</p>
</div></section>
<section class="section"><div class="container narrow">
<div class="table-card" style="padding:clamp(1.25rem,3vw,2rem)">
<h2>Database setup required</h2>
<p>Before using product records, watchlists, competitor research and keyword tracking, take a current backup of your Laravel database. Then run the pending Laravel migration from the protected admin system-maintenance screen.</p>
<div class="alert" style="margin-top:1rem"><strong>Important:</strong> This module uses additive tables only. Do not run <code>migrate:fresh</code>, reset the database, or delete existing tables.</div>
<p class="muted">Until the migration is applied, this page stays in setup mode and will not query missing tables. Your existing portal data remains untouched.</p>
<a class="button secondary" href="{{ route('dashboard') }}">Back to Dashboard</a>
</div></div></section>
@endsection
