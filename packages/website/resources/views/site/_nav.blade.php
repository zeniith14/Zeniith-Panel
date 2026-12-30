<nav class="flex flex-wrap gap-3" aria-label="Menu del sito">
    <a class="text-brand-600" href="{{ route('site.home') }}">Home</a>
    @foreach ($menu as $item)<a class="text-brand-600" href="{{ route('site.page', $item->slug) }}">{{ $item->title }}</a>@endforeach
    <a class="text-brand-600" href="{{ route('site.blog') }}">Blog</a>
    <a class="text-brand-600" href="{{ route('site.contact') }}">Contatti</a>
</nav>
