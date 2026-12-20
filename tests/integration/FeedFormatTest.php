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
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class FeedFormatTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    public function setUp(): void
    {
        parent::setUp();

        $this->extension('ianm-syndication');

        // Content deliberately contains HTML tags and entities so we can assert
        // how the plain-text and html-passthrough render modes differ.
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Tom & Jerry: "A Tale"', 'slug' => 'tom-and-jerry', 'user_id' => 2, 'first_post_id' => 1, 'last_post_id' => 1, 'last_posted_at' => Carbon::now(), 'last_posted_user_id' => 2, 'created_at' => Carbon::now()->subHours(1), 'comment_count' => 1, 'is_private' => false],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>hello <em>world</em> &amp; friends</p></t>', 'created_at' => Carbon::now()->subHours(1), 'is_private' => false],
            ],
        ]);
    }

    #[Test]
    public function atom_entry_has_published_and_updated_dates()
    {
        $response = $this->send($this->request('GET', '/atom'));
        $body = (string) $response->getBody();

        $this->assertEquals(200, $response->getStatusCode());

        // Atom 1.0 spec (RFC 4287): some feed readers require <published> on
        // every entry to display a first-posted date. <updated> alone is
        // treated as "last modified" and can confuse readers.
        $this->assertMatchesRegularExpression('#<entry>.*<published>[^<]+</published>.*</entry>#s', $body);
        $this->assertMatchesRegularExpression('#<entry>.*<updated>[^<]+</updated>.*</entry>#s', $body);
    }

    #[Test]
    public function atom_content_declares_type_attribute()
    {
        // Default html setting is off, so content should be plain text.
        $response = $this->send($this->request('GET', '/atom'));
        $body = (string) $response->getBody();

        // Atom <content> defaults to type="text" when the attribute is absent,
        // but some validators (and some readers) require an explicit type.
        $this->assertStringContainsString('<content type="text">', $body);
        $this->assertStringNotContainsString('<content type="html">', $body);
    }

    #[Test]
    public function atom_content_declares_html_type_when_html_setting_enabled()
    {
        $this->setting('ianm-syndication.plugin.html', '1');

        $response = $this->send($this->request('GET', '/atom'));
        $body = (string) $response->getBody();

        $this->assertStringContainsString('<content type="html">', $body);
        $this->assertStringNotContainsString('<content type="text">', $body);
    }

    #[Test]
    public function plain_text_mode_decodes_entities()
    {
        // html setting is off by default.
        $response = $this->send($this->request('GET', '/atom'));
        $body = (string) $response->getBody();

        // The post body contains `<em>world</em> &amp; friends`. In plain-text
        // mode we strip tags AND decode entities, so the ampersand should be
        // rendered literally inside the CDATA block rather than as `&amp;`.
        $this->assertStringContainsString('hello world & friends', $body);
        $this->assertStringNotContainsString('&amp; friends', $body);
    }

    #[Test]
    public function html_mode_preserves_markup_and_entities()
    {
        $this->setting('ianm-syndication.plugin.html', '1');

        $response = $this->send($this->request('GET', '/atom'));
        $body = (string) $response->getBody();

        // In html passthrough mode the `<em>` should survive. Because it is
        // inside CDATA the feed reader will render it as HTML.
        $this->assertStringContainsString('<em>world</em>', $body);
    }

    #[Test]
    public function rss_feed_escapes_plain_text_as_html()
    {
        $response = $this->send($this->request('GET', '/rss'));
        $body = (string) $response->getBody();

        // RSS <description> is HTML to feed readers, so the decoded text goes back out escaped.
        $this->assertStringContainsString('hello world &amp; friends', $body);
    }

    #[Test]
    public function plain_text_summaries_end_with_an_ellipsis_character()
    {
        $this->database()->table('posts')->where('id', 1)->update(['content' => '<t><p>'.str_repeat('word ', 200).'</p></t>']);

        $body = (string) $this->send($this->request('GET', '/atom'))->getBody();

        $this->assertStringContainsString('word…', $body);
        $this->assertStringNotContainsString('&hellip;', $body);
    }

    #[Test]
    public function plain_text_summaries_keep_literal_angle_brackets()
    {
        $this->database()->table('posts')->where('id', 1)->update(['content' => '<t><p>I &lt;3 this, a &lt; b, then &lt;b&gt;bold '.str_repeat('word ', 100).'</p></t>']);

        $rss = new \DOMDocument();
        $rss->loadXML(trim((string) $this->send($this->request('GET', '/rss'))->getBody()));
        $description = (new \DOMXPath($rss))->evaluate('string(/rss/channel/item/description)');

        $this->assertStringStartsWith('I &lt;3 this, a &lt; b, then &lt;b&gt;bold word', $description);
        $this->assertStringEndsWith('word…', $description);

        $atom = new \DOMDocument();
        $atom->loadXML(trim((string) $this->send($this->request('GET', '/atom'))->getBody()));
        $xpath = new \DOMXPath($atom);
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');
        $content = $xpath->evaluate('string(/atom:feed/atom:entry/atom:content)');

        $this->assertStringStartsWith('I <3 this, a < b, then <b>bold word', $content);
        $this->assertStringEndsWith('word…', $content);
        $this->assertLessThanOrEqual(400, mb_strlen($content));
    }

    #[Test]
    public function rss_titles_are_escaped_as_html()
    {
        $this->database()->table('discussions')->where('id', 1)->update(['title' => 'Why <b> & <i> break']);

        $rss = new \DOMDocument();
        $rss->loadXML(trim((string) $this->send($this->request('GET', '/rss/d/1'))->getBody()));
        $xpath = new \DOMXPath($rss);

        $this->assertSame('Why &lt;b&gt; &amp; &lt;i&gt; break', $xpath->evaluate('string(/rss/channel/item/title)'));
    }
}
