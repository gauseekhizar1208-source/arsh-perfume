{{-- XML declaration is prepended in SeoController: a literal "<?xml" here is a PHP parse error when short_open_tag is on --}}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach($urls as $u)
    <url>
        <loc>{{ $u['loc'] }}</loc>
        @if($u['lastmod'])<lastmod>{{ $u['lastmod'] }}</lastmod>@endif
    </url>
@endforeach
</urlset>
