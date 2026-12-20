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
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class FeedWellFormednessTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    private const TITLE = 'Tom ]]><injected/><![CDATA[ & Jerry';

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'ianm-syndication');

        $this->prepareDatabase([
            Tag::class => [
                ['id' => 1, 'name' => 'General ]]><injected/>', 'slug' => 'general', 'position' => 0],
            ],
            User::class => [
                $this->normalUser(),
            ],
            Discussion::class => [
                ['id' => 1, 'title' => self::TITLE, 'slug' => 'tom-and-jerry', 'user_id' => 2, 'first_post_id' => 1, 'last_post_id' => 1, 'last_posted_at' => Carbon::now(), 'last_posted_user_id' => 2, 'created_at' => Carbon::now()->subHours(1), 'comment_count' => 1, 'is_private' => false],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => "<t><p>before ]]&gt;&lt;injected/&gt; after \u{8}bell</p></t>", 'created_at' => Carbon::now()->subHours(1), 'is_private' => false],
            ],
        ]);
    }

    public static function feeds(): array
    {
        // RSS readers treat <description> as HTML, so plain text must reach them escaped; Atom says type="text".
        $rss = 'before ]]&gt;&lt;injected/&gt; after bell';
        $atom = 'before ]]><injected/> after bell';

        return [
            'rss discussions'  => ['/rss/discussions', '/rss/channel/item/title', '/rss/channel/item/description', $rss],
            'rss activity'     => ['/rss', '/rss/channel/item/title', '/rss/channel/item/description', $rss],
            'rss discussion'   => ['/rss/d/1', '/rss/channel/item/title', '/rss/channel/item/description', $rss],
            'rss tag'          => ['/rss/t/general', '/rss/channel/item/title', '/rss/channel/item/description', $rss],
            'atom discussions' => ['/atom/discussions', '/atom:feed/atom:entry/atom:title', '/atom:feed/atom:entry/atom:content', $atom],
            'atom discussion'  => ['/atom/d/1', '/atom:feed/atom:entry/atom:title', '/atom:feed/atom:entry/atom:content', $atom],
            'atom user posts'  => ['/atom/u/normal/posts', '/atom:feed/atom:entry/atom:title', '/atom:feed/atom:entry/atom:content', $atom],
        ];
    }

    #[Test]
    #[DataProvider('feeds')]
    public function user_content_cannot_break_out_of_the_feed_markup(string $path, string $title, string $content, string $expected): void
    {
        $response = $this->send($this->request('GET', $path));
        $this->assertEquals(200, $response->getStatusCode());

        $document = new DOMDocument();
        $this->assertTrue(@$document->loadXML(trim((string) $response->getBody())), "$path is not well-formed XML");

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');

        $this->assertSame(0.0, $xpath->evaluate('count(//injected | //atom:injected)'));
        $this->assertSame(str_starts_with($path, '/rss') ? e(self::TITLE) : self::TITLE, $xpath->evaluate("string($title)"));
        $this->assertSame($expected, $xpath->evaluate("string($content)"));
    }

    #[Test]
    public function html_mode_rss_description_keeps_the_formatter_html(): void
    {
        $this->setting('ianm-syndication.plugin.html', '1');

        $document = new DOMDocument();
        $this->assertTrue(@$document->loadXML(trim((string) $this->send($this->request('GET', '/rss/discussions'))->getBody())));

        $this->assertSame('<p>before ]]&gt;&lt;injected/&gt; after bell</p>', (new DOMXPath($document))->evaluate('string(/rss/channel/item/description)'));
    }
}
