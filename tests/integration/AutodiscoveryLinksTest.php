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
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class AutodiscoveryLinksTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'ianm-syndication');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
            Tag::class => [
                ['id' => 1, 'name' => 'General', 'slug' => 'general', 'description' => null, 'color' => '#000', 'position' => 0, 'parent_id' => null, 'is_restricted' => false, 'is_hidden' => false],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'First', 'slug' => 'first', 'user_id' => 2, 'first_post_id' => 1, 'last_post_id' => 1, 'last_posted_at' => Carbon::now(), 'last_posted_user_id' => 2, 'created_at' => Carbon::now(), 'comment_count' => 1, 'is_private' => false],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>body</p></t>', 'created_at' => Carbon::now(), 'is_private' => false],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => 1],
            ],
        ]);
    }

    public static function pages(): array
    {
        return [
            'index'      => ['/', ['', '/discussions']],
            'tag'        => ['/t/general', ['', '/discussions', '/t/general', '/t/general/discussions']],
            'discussion' => ['/d/1-first', ['', '/discussions', '/d/1-first']],
            'user'       => ['/u/normal', ['', '/discussions', '/u/normal/posts']],
        ];
    }

    public static function formats(): array
    {
        $cases = [];

        foreach (self::pages() as $page => [$path, $feeds]) {
            foreach (['rss' => 'application/rss+xml', 'atom' => 'application/atom+xml'] as $format => $type) {
                $cases["$page, $format"] = [$path, $feeds, $format, $type];
            }
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('formats')]
    public function autodiscovery_links_use_configured_format(string $path, array $feeds, string $format, string $type)
    {
        $this->setting('ianm-syndication.plugin.forum-format', $format);

        $links = $this->alternateLinks($path);

        $expected = array_map(fn ($feed) => [$type, 'http://localhost/'.$format.$feed], $feeds);

        $this->assertEquals($expected, $links);
    }

    #[Test]
    public function autodiscovery_links_default_to_atom()
    {
        $this->assertEquals([
            ['application/atom+xml', 'http://localhost/atom'],
            ['application/atom+xml', 'http://localhost/atom/discussions'],
        ], $this->alternateLinks('/'));
    }

    public static function invalidFormats(): array
    {
        return [
            'unknown' => ['json'],
            'empty'   => [''],
            'null'    => [null],
        ];
    }

    #[Test]
    #[DataProvider('invalidFormats')]
    public function autodiscovery_links_fall_back_to_atom_for_invalid_format(?string $format)
    {
        $this->setting('ianm-syndication.plugin.forum-format', $format);

        $this->assertEquals([
            ['application/atom+xml', 'http://localhost/atom'],
            ['application/atom+xml', 'http://localhost/atom/discussions'],
        ], $this->alternateLinks('/'));
    }

    #[Test]
    public function advertised_rss_feeds_are_served_as_rss()
    {
        $this->setting('ianm-syndication.plugin.forum-format', 'rss');

        $links = $this->alternateLinks('/t/general');

        $this->assertCount(4, $links);

        foreach ($links as [$type, $href]) {
            $response = $this->send($this->request('GET', parse_url($href, PHP_URL_PATH)));

            $this->assertEquals(200, $response->getStatusCode(), $href);
            $this->assertStringStartsWith($type, $response->getHeaderLine('Content-Type'), $href);
        }
    }

    /**
     * @return array<array{string, string}> [type, href] of each feed link in the page head
     */
    private function alternateLinks(string $path): array
    {
        $response = $this->send($this->request('GET', $path));

        $this->assertEquals(200, $response->getStatusCode());

        $this->assertMatchesRegularExpression('#<head>(.*)</head>#s', (string) $response->getBody());
        preg_match('#<head>(.*)</head>#s', (string) $response->getBody(), $head);

        preg_match_all('#<link rel="alternate" type="([^"]+)"[^>]*href="([^"]+)"#', $head[1], $matches, PREG_SET_ORDER);

        return array_map(fn ($match) => [$match[1], $match[2]], $matches);
    }
}
