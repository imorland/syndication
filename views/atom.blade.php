{!! '<'.'?xml version="1.0" encoding="utf-8"?'.'>' !!}

<feed xmlns="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">

    <title>{!! \IanM\FlarumFeeds\Xml::cdata($title) !!}</title>
    <subtitle>{!! \IanM\FlarumFeeds\Xml::cdata($description) !!}</subtitle>
    <link href="{{ $self_link }}" rel="self" />
    <link href="{{ $link }}/" />
    <id>{{ $id }}</id>
    <updated>{{ $pubDate->format(DateTime::ATOM) }}</updated>

    @foreach ($entries as $entry)
    <entry>
        <title>{!! \IanM\FlarumFeeds\Xml::cdata($entry['title']) !!}</title>
        <link rel="alternate" type="text/html" href="{{ $entry['link'] }}"/>
        @if (!empty($entry['image']))
        <link rel="enclosure" href="{{ $entry['image']->url }}"@if ($entry['image']->type) type="{{ $entry['image']->type }}"@endif />
        <media:content url="{{ $entry['image']->url }}" medium="image"@if ($entry['image']->type) type="{{ $entry['image']->type }}"@endif />
        <media:thumbnail url="{{ $entry['image']->url }}" />
        @endif
        <id>{{ $entry['id'] }}</id>
        <published>{{ $entry['pubdate']->format(DateTime::ATOM) }}</published>
        <updated>{{ ($entry['updated'] ?? $entry['pubdate'])->format(DateTime::ATOM) }}</updated>
        <content type="{{ $html ? 'html' : 'text' }}">{!! \IanM\FlarumFeeds\Xml::cdata($entry['content']) !!}</content>
        <author>
            <name>{!! \IanM\FlarumFeeds\Xml::cdata($entry['author']) !!}</name>
        </author>
    </entry>
    @endforeach

</feed>
