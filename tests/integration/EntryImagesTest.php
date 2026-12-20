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

namespace IanM\FlarumFeeds\Tests\integration;

use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class EntryImagesTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const MEDIA = 'http://search.yahoo.com/mrss/';

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-syndication');

        // Core has no image markup of its own; bundled Markdown and BBCode both render this tag.
        $this->extend((new Extend\Formatter())->configure(function ($config) {
            $config->BBCodes->addFromRepository('IMG');
        }));

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'With pictures', 'slug' => 'with-pictures', 'user_id' => 2, 'first_post_id' => 1, 'last_post_id' => 2, 'last_posted_at' => Carbon::now()->subHours(1), 'last_posted_user_id' => 2, 'created_at' => Carbon::now()->subHours(3), 'comment_count' => 2, 'is_private' => false],
                ['id' => 2, 'title' => 'Words only', 'slug' => 'words-only', 'user_id' => 2, 'first_post_id' => 3, 'last_post_id' => 3, 'last_posted_at' => Carbon::now()->subHours(2), 'last_posted_user_id' => 2, 'created_at' => Carbon::now()->subHours(2), 'comment_count' => 1, 'is_private' => false],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<r><p>Look at this <IMG src="https://cdn.example/first.png">[img]https://cdn.example/first.png[/img]</IMG></p></r>', 'created_at' => Carbon::now()->subHours(3), 'is_private' => false],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'user_id' => 2, 'type' => 'comment', 'content' => '<r><p>And this <IMG src="https://cdn.example/reply.jpg">[img]https://cdn.example/reply.jpg[/img]</IMG></p></r>', 'created_at' => Carbon::now()->subHours(1), 'is_private' => false],
                ['id' => 3, 'discussion_id' => 2, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Nothing to see</p></t>', 'created_at' => Carbon::now()->subHours(2), 'is_private' => false],
            ],
        ]);
    }

    private function feed(string $path): DOMXPath
    {
        $response = $this->send($this->request('GET', $path));

        $this->assertEquals(200, $response->getStatusCode());

        $document = new DOMDocument();
        $this->assertTrue($document->loadXML(trim((string) $response->getBody())), "$path is not well-formed XML");

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('media', self::MEDIA);
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');

        return $xpath;
    }

    /**
     * @return array<string, string|null> Each entry's title and its media:content URL.
     */
    private function rssImages(DOMXPath $feed): array
    {
        $images = [];

        foreach ($feed->query('/rss/channel/item') as $item) {
            $images[$feed->evaluate('string(title)', $item)] = $feed->evaluate('string(media:content/@url)', $item) ?: null;
        }

        return $images;
    }

    #[Test]
    public function rss_items_carry_the_first_image_of_their_post_as_media(): void
    {
        $feed = $this->feed('/rss/discussions');

        $this->assertSame(['Words only' => null, 'With pictures' => 'https://cdn.example/first.png'], $this->rssImages($feed));

        $item = $feed->query('/rss/channel/item[title="With pictures"]')->item(0);
        $this->assertSame('image', $feed->evaluate('string(media:content/@medium)', $item));
        $this->assertSame('image/png', $feed->evaluate('string(media:content/@type)', $item));
        $this->assertSame('https://cdn.example/first.png', $feed->evaluate('string(media:thumbnail/@url)', $item));
        $this->assertSame(0.0, $feed->evaluate('count(enclosure)', $item));
    }

    #[Test]
    public function atom_entries_carry_the_image_as_an_enclosure_link_and_media(): void
    {
        $feed = $this->feed('/atom/discussions');

        $entry = $feed->query('/atom:feed/atom:entry[atom:title="With pictures"]')->item(0);
        $this->assertSame('https://cdn.example/first.png', $feed->evaluate('string(atom:link[@rel="enclosure"]/@href)', $entry));
        $this->assertSame('image/png', $feed->evaluate('string(atom:link[@rel="enclosure"]/@type)', $entry));
        $this->assertSame('https://cdn.example/first.png', $feed->evaluate('string(media:content/@url)', $entry));
        $this->assertSame('https://cdn.example/first.png', $feed->evaluate('string(media:thumbnail/@url)', $entry));

        $plain = $feed->query('/atom:feed/atom:entry[atom:title="Words only"]')->item(0);
        $this->assertSame(0.0, $feed->evaluate('count(atom:link[@rel="enclosure"] | media:content | media:thumbnail)', $plain));
    }

    #[Test]
    public function activity_feed_entries_use_the_last_post_image(): void
    {
        $this->assertSame(
            ['With pictures' => 'https://cdn.example/reply.jpg', 'Words only' => null],
            $this->rssImages($this->feed('/rss'))
        );
    }

    #[Test]
    public function discussion_feed_entries_use_each_post_image(): void
    {
        $feed = $this->feed('/rss/d/1');

        $urls = [];
        foreach ($feed->query('/rss/channel/item/media:content/@url') as $url) {
            $urls[] = $url->value;
        }

        $this->assertSame(['https://cdn.example/reply.jpg', 'https://cdn.example/first.png'], $urls);
    }

    #[Test]
    public function user_posts_feed_entries_use_each_post_image(): void
    {
        $feed = $this->feed('/atom/u/normal/posts');

        $this->assertSame(2.0, $feed->evaluate('count(/atom:feed/atom:entry/atom:link[@rel="enclosure"])'));
        $this->assertSame('image/jpeg', $feed->evaluate('string(/atom:feed/atom:entry/atom:link[@href="https://cdn.example/reply.jpg"]/@type)'));
    }

    #[Test]
    public function plain_text_content_still_gets_the_image(): void
    {
        $feed = $this->feed('/rss/discussions');
        $item = $feed->query('/rss/channel/item[title="With pictures"]')->item(0);

        $this->assertStringNotContainsString('<img', $feed->evaluate('string(description)', $item));
        $this->assertSame('https://cdn.example/first.png', $feed->evaluate('string(media:content/@url)', $item));
    }

    #[Test]
    public function no_images_when_the_setting_is_off(): void
    {
        $this->setting('ianm-syndication.plugin.entry-images', '0');

        foreach (['/rss/discussions', '/rss', '/rss/d/1'] as $path) {
            $this->assertSame(0.0, $this->feed($path)->evaluate('count(//media:content | //media:thumbnail)'), $path);
        }

        foreach (['/atom/discussions', '/atom/u/normal/posts'] as $path) {
            $this->assertSame(0.0, $this->feed($path)->evaluate('count(//atom:link[@rel="enclosure"] | //media:content)'), $path);
        }
    }
}
