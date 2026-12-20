<?php

/*
 * Copyright or © or Copr. flarum-ext-syndication contributor : Amaury
 * Carrade (2016)
 *
 * https://amaury.carrade.eu
 *
 * This software is a computer program whose purpose is to provides RSS
 * and Atom feeds to Flarum.
 *
 * This software is governed by the CeCILL-B license under French law and
 * abiding by the rules of distribution of free software.  You can  use,
 * modify and/ or redistribute the software under the terms of the CeCILL-B
 * license as circulated by CEA, CNRS and INRIA at the following URL
 * "http://www.cecill.info".
 *
 * As a counterpart to the access to the source code and  rights to copy,
 * modify and redistribute granted by the license, users are provided only
 * with a limited warranty  and the software's author,  the holder of the
 * economic rights,  and the successive licensors  have only  limited
 * liability.
 *
 * In this respect, the user's attention is drawn to the risks associated
 * with loading,  using,  modifying and/or developing or reproducing the
 * software by the user in light of its specific status of free software,
 * that may mean  that it is complicated to manipulate,  and  that  also
 * therefore means  that it is reserved for developers  and  experienced
 * professionals having in-depth computer knowledge. Users are therefore
 * encouraged to load and test the software's suitability as regards their
 * requirements in conditions enabling the security of their systems and/or
 * data to be ensured and,  more generally, to use and operate it in the
 * same conditions as regards security.
 *
 * The fact that you are presently reading this means that you have had
 * knowledge of the CeCILL-B license and that you accept its terms.
 *
 */

namespace IanM\FlarumFeeds\Tests\unit;

use IanM\FlarumFeeds\EntryImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EntryImageTest extends TestCase
{
    private const BASE = 'https://forum.example/community';

    #[Test]
    public function finds_the_first_image(): void
    {
        $image = EntryImage::first('<p>Hi</p><p><img src="https://cdn.example/a.png" alt="a"> <img src="https://cdn.example/b.jpg"></p>', self::BASE);

        $this->assertSame('https://cdn.example/a.png', $image?->url);
        $this->assertSame('image/png', $image?->type);
    }

    #[Test]
    public function returns_null_without_an_image(): void
    {
        $this->assertNull(EntryImage::first('<p>No pictures here, just <a href="https://x.example/a.png">a link</a>.</p>', self::BASE));
        $this->assertNull(EntryImage::first('', self::BASE));
    }

    #[Test]
    public function skips_emoji_and_unusable_sources(): void
    {
        $html = '<p><img class="emoji" draggable="false" alt="😀" src="https://cdn.jsdelivr.net/gh/twitter/twemoji@14/assets/72x72/1f600.png">'
            .'<img src="data:image/png;base64,iVBORw0KGgo=">'
            .'<img src="javascript:alert(1)">'
            .'<img src="">'
            .'<img alt="no source">'
            .'<img src="https://cdn.example/photo.webp"></p>';

        $this->assertSame('https://cdn.example/photo.webp', EntryImage::first($html, self::BASE)?->url);
    }

    #[Test]
    public function skips_mention_icons(): void
    {
        $html = '<p><a href="/g/mods" class="GroupMention"><img class="icon IconImage" src="https://forum.example/assets/mods.png" alt="">Mods</a> look:</p>'
            .'<p><img src="https://cdn.example/photo.jpg"></p>';

        $this->assertSame('https://cdn.example/photo.jpg', EntryImage::first($html, self::BASE)?->url);
    }

    #[Test]
    public function skips_images_in_spoilers(): void
    {
        $html = '<details class="spoiler"><p><img src="https://cdn.example/block-spoiler.png"></p></details>'
            .'<p><span class="spoiler" data-spoiler=""><img src="https://cdn.example/inline-spoiler.png"></span></p>'
            .'<p><img src="https://cdn.example/visible.png"></p>';

        $this->assertSame('https://cdn.example/visible.png', EntryImage::first($html, self::BASE)?->url);
        $this->assertNull(EntryImage::first('<details><summary>More</summary><img src="https://cdn.example/hidden.png"></details>', self::BASE));
    }

    #[Test]
    public function skips_malformed_urls(): void
    {
        $html = '<img src="https://cdn.example:99999/a.png"><img src="//:80/b.png"><img src="https:///c.png"><img src="https://cdn.example/d.png">';

        $this->assertSame('https://cdn.example/d.png', EntryImage::first($html, self::BASE)?->url);
    }

    #[Test]
    public function decodes_entities_in_the_source(): void
    {
        $image = EntryImage::first('<img src="https://cdn.example/img.php?w=1&amp;h=2">', self::BASE);

        $this->assertSame('https://cdn.example/img.php?w=1&h=2', $image?->url);
        $this->assertNull($image?->type);
    }

    public static function relativeSources(): array
    {
        return [
            'root-relative'     => ['/assets/files/a.png', 'https://forum.example/assets/files/a.png'],
            'path-relative'     => ['assets/files/a.png', 'https://forum.example/community/assets/files/a.png'],
            'protocol-relative' => ['//cdn.example/a.png', 'https://cdn.example/a.png'],
        ];
    }

    #[Test]
    #[DataProvider('relativeSources')]
    public function makes_relative_sources_absolute(string $src, string $expected): void
    {
        $this->assertSame($expected, EntryImage::first('<img src="'.$src.'">', self::BASE)?->url);
    }

    public static function types(): array
    {
        return [
            ['a.jpg', 'image/jpeg'],
            ['a.JPEG', 'image/jpeg'],
            ['a.gif', 'image/gif'],
            ['a.webp', 'image/webp'],
            ['a.avif', 'image/avif'],
            ['a.svg', 'image/svg+xml'],
            ['a.png?v=3', 'image/png'],
            ['image', null],
        ];
    }

    #[Test]
    #[DataProvider('types')]
    public function guesses_the_type_from_the_extension(string $path, ?string $type): void
    {
        $this->assertSame($type, EntryImage::first('<img src="https://cdn.example/'.$path.'">', self::BASE)?->type);
    }

    #[Test]
    public function handles_non_ascii_content(): void
    {
        $image = EntryImage::first('<p>Café ☕ <img src="https://cdn.example/café.png" alt="Café"></p>', self::BASE);

        $this->assertSame('https://cdn.example/café.png', $image?->url);
    }
}
