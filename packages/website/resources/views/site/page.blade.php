@extends('layouts.public')

@section('title', $page->title)

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    @include('website::site._nav')
    <article class="{{ $card }} space-y-3 [&_a]:text-brand-600 [&_h2]:font-semibold [&_ul]:list-disc [&_ul]:pl-5">{{ $page->html() }}</article>
@endsection
