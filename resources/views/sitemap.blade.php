<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; ?>

<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url><loc>{{ route('carrieres.index') }}</loc><changefreq>daily</changefreq></url>
@foreach ($postings as $posting)
    <url><loc>{{ route('carrieres.show', $posting->slug) }}</loc><lastmod>{{ $posting->updated_at->toDateString() }}</lastmod></url>
@endforeach
</urlset>
