{!! '<'.'?xml version="1.0" encoding="utf-8"?'.'>' !!}

<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">

    <channel>
        <title><![CDATA[{!! $title !!}]]></title>
        @if (!empty($description))<description><![CDATA[{!! $description !!}]]></description>@endif
        <link><![CDATA[{!! $link !!}]]></link>
        <pubDate>{{ $pubDate->format(DateTime::RSS) }}</pubDate>
        <atom:link href="{{ $self_link }}" rel="self" type="application/rss+xml" />

        @foreach ($entries as $entry)
        <item>
            <title><![CDATA[{!! $entry['title'] !!}]]></title>
            <link>{{ $entry['link'] }}</link>
            <description><![CDATA[{!! $entry['content'] !!}]]></description>
            <guid isPermaLink="true">{{ $entry['id'] }}</guid>
            <pubDate>{{ $entry['pubdate']->format(DateTime::RSS) }}</pubDate>
            @if (!empty($entry['image']))
            <media:content url="{{ $entry['image']->url }}" medium="image"@if ($entry['image']->type) type="{{ $entry['image']->type }}"@endif />
            <media:thumbnail url="{{ $entry['image']->url }}" />
            @endif
        </item>
        @endforeach

    </channel>

</rss>
