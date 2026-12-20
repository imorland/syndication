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

namespace IanM\FlarumFeeds\Controller;

use DateTime;
use Flarum\Api\Client as ApiClient;
use Flarum\Http\RequestUtil;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use IanM\FlarumFeeds\Api\ApiErrorException;
use IanM\FlarumFeeds\EntryImage;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Str;
use Laminas\Diactoros\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Abstract feed displayer.
 */
abstract class AbstractFeedController implements RequestHandlerInterface
{
    /**
     * @var string Must be defined by the subclasses to contain the last bit of the route name
     */
    protected $routeName;

    /**
     * Content-Types for feeds.
     *
     * @var array
     */
    protected $content_types = [
        'rss'  => 'application/rss+xml',
        'atom' => 'application/atom+xml',
    ];

    public function __construct(protected Factory $view, protected ApiClient $api, protected TranslatorInterface $translator, protected SettingsRepositoryInterface $settings, protected UrlGenerator $url)
    {
    }

    /**
     * @param ServerRequestInterface $request
     *
     * @return ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $feed_type = $this->getFeedType($request);
        $feed_type = in_array($feed_type, ['rss', 'atom']) ? $feed_type : 'rss';

        $feed_content = array_merge($this->getFeedContent($request), [
            'self_link'  => $this->getFeedSelf($request->getQueryParams(), $feed_type),
            'id'         => $this->getFeedId($request->getQueryParams(), $feed_type),
            'html'       => $this->getSetting('html'),
        ]);

        $response = new Response();
        $response->getBody()->write($this->view->make('flarum-feeds::'.$feed_type, $feed_content)->render());

        /**
         * @var DateTime $lastModified
         */
        $lastModified = $feed_content['lastModified'];

        if ($lastModified != null) {
            $lastModified->setTimezone(new \DateTimeZone('UTC'));
            $response = $response->withHeader('Last-Modified', $lastModified->format('D, d M Y H:i:s \G\M\T'));
        }

        return $response->withHeader('Content-Type', $this->content_types[$feed_type].'; charset=utf-8');
    }

    /**
     * Returns a setting for this extension.
     *
     * @param string $key The key.
     *
     * @return mixed The setting's value.
     */
    protected function getSetting($key)
    {
        return $this->settings->get('ianm-syndication.plugin.'.$key);
    }

    /**
     * @param ServerRequestInterface $request A request.
     *
     * @return User The actor for this request.
     */
    protected function getActor(ServerRequestInterface $request): User
    {
        return RequestUtil::getActor($request);
    }

    /**
     * Retrieves an API response from the given endpoint.
     *
     * @param Request $request
     * @param string  $endpoint The API endpoint.
     * @param User    $actor    The request actor.
     * @param array   $params   The API request parameters (if any).
     * @param array   $body     The API request body (if any).
     *
     * @throws ApiErrorException If the API answers with an error document instead of throwing.
     *
     * @return \stdClass API response.
     */
    protected function getAPIDocument(Request $request, string $endpoint, User $actor, array $params = [], array $body = [])
    {
        $response = $this->api->withoutErrorHandling()->withParentRequest($request)->withQueryParams($params)->withBody($body)->withActor($actor)->get($endpoint);

        // Errors can still come back as a document: 2.0.x keeps the first call's error handling mode
        // (https://github.com/flarum/framework/pull/5327), and api middleware may answer instead of throwing.
        if ($response->getStatusCode() >= 400) {
            throw new ApiErrorException($endpoint, $response->getStatusCode(), (string) $response->getBody());
        }

        return json_decode($response->getBody());
    }

    /**
     * Get the result of an API request to show the forum.
     *
     * @param Request $request
     * @param User    $actor
     *
     * @return \stdClass
     */
    protected function getForumDocument(Request $request, User $actor)
    {
        return $this->getAPIDocument($request, '/', $actor)->data;
    }

    /**
     * Gets a related object in an API document.
     *
     * @return \stdClass|null The related object from the document.
     */
    protected function getRelationship(\stdClass $document, ?\stdClass $relationship)
    {
        if (!isset($document->included, $relationship->data)) {
            return null;
        }

        foreach ($document->included as $included) {
            if ($included->type == $relationship->data->type && $included->id == $relationship->data->id) {
                return $included->attributes;
            }
        }

        return null;
    }

    /**
     * @param string|null $html The entry's post HTML, before it is stripped or summarized.
     */
    protected function getEntryImage(?string $html): ?EntryImage
    {
        if (!$this->getSetting('entry-images') || $html === null) {
            return null;
        }

        return EntryImage::first($html, $this->url->to('forum')->base());
    }

    /**
     * Summarizes the given content, if enabled in the extension' settings.
     *
     * @param string $content The content.
     * @param int    $length  The maximal length of the content.
     *
     * @return string The content, summarized if needed.
     */
    protected function summarize($content, $length = 400)
    {
        if ($this->getSetting('full-text')) {
            return $content;
        } else {
            // Plain-text content has had its entities decoded, so a literal "<" in it is not markup.
            return $this->truncate($content, $length, ['ending' => '…', 'exact' => false, 'html' => (bool) $this->getSetting('html')]);
        }
    }

    /**
     * Removes the HTML from the given content, if enabled in the extension' settings.
     *
     * @param string $content The content.
     *
     * @return string The content, without HTML if needed.
     */
    protected function stripHTML($content)
    {
        if ($this->getSetting('html')) {
            return $content;
        }

        // Plain text carries the characters themselves; the RSS template escapes it again for <description>.
        $content = strip_tags($content);
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $content));
    }

    /**
     * Parses a date in an API response.
     *
     * @param string $date A date
     *
     * @return DateTime A DateTime representation.
     */
    protected function parseDate($date)
    {
        return DateTime::createFromFormat(DateTime::ATOM, $date);
    }

    /**
     * Truncates text.
     *
     * Cuts a string to the length of $length and replaces the last characters
     * with the ending if the text is longer than length.
     *
     * ### Options:
     *
     * - `ending` Will be used as Ending and appended to the trimmed string
     * - `exact` If false, $text will not be cut mid-word
     * - `html` If true, HTML tags would be handled correctly
     *
     * @param string $text    String to truncate.
     * @param int    $length  Length of returned string, including ellipsis.
     * @param array  $options An array of html attributes and options.
     *
     * @return string Trimmed string.
     *
     * @link http://book.cakephp.org/view/1469/Text#truncate-1625
     */
    public function truncate($text, $length = 100, $options = [])
    {
        $default = [
            'ending' => '&hellip;', 'exact' => true, 'html' => false,
        ];
        $options = array_merge($default, $options);

        $ending = $options['ending'];
        $exact = $options['exact'];
        $html = $options['html'];

        if ($html) {
            if (mb_strlen(preg_replace('/<.*?>/', '', $text)) <= $length) {
                return $text;
            }
            $totalLength = mb_strlen(strip_tags($ending));
            $openTags = [];
            $truncate = '';

            preg_match_all('/(<\/?([\w+]+)[^>]*>)?([^<>]*)/', $text, $tags, PREG_SET_ORDER);
            foreach ($tags as $tag) {
                if (!preg_match('/img|br|input|hr|area|base|basefont|col|frame|isindex|link|meta|param/s', $tag[2])) {
                    if (preg_match('/<[\w]+[^>]*>/s', $tag[0])) {
                        array_unshift($openTags, $tag[2]);
                    } elseif (preg_match('/<\/([\w]+)[^>]*>/s', $tag[0], $closeTag)) {
                        $pos = array_search($closeTag[1], $openTags);
                        if ($pos !== false) {
                            array_splice($openTags, $pos, 1);
                        }
                    }
                }
                $truncate .= $tag[1];

                $contentLength = mb_strlen(preg_replace('/&[0-9a-z]{2,8};|&#[0-9]{1,7};|&#x[0-9a-f]{1,6};/i', ' ', $tag[3]));
                if ($contentLength + $totalLength > $length) {
                    $left = $length - $totalLength;
                    $entitiesLength = 0;
                    if (preg_match_all('/&[0-9a-z]{2,8};|&#[0-9]{1,7};|&#x[0-9a-f]{1,6};/i', $tag[3], $entities, PREG_OFFSET_CAPTURE)) {
                        foreach ($entities[0] as $entity) {
                            if ($entity[1] + 1 - $entitiesLength <= $left) {
                                $left--;
                                $entitiesLength += mb_strlen($entity[0]);
                            } else {
                                break;
                            }
                        }
                    }

                    $truncate .= mb_substr($tag[3], 0, $left + $entitiesLength);
                    break;
                } else {
                    $truncate .= $tag[3];
                    $totalLength += $contentLength;
                }
                if ($totalLength >= $length) {
                    break;
                }
            }
        } else {
            if (mb_strlen($text) <= $length) {
                return $text;
            } else {
                $truncate = mb_substr($text, 0, $length - mb_strlen($ending));
            }
        }
        if (!$exact) {
            $spacepos = mb_strrpos($truncate, ' ');
            if ($spacepos) {
                if ($html) {
                    $bits = mb_substr($truncate, $spacepos);
                    preg_match_all('/<\/([a-z]+)>/', $bits, $droppedTags, PREG_SET_ORDER);
                    if (!empty($droppedTags)) {
                        foreach ($droppedTags as $closingTag) {
                            if (!in_array($closingTag[1], $openTags)) {
                                array_unshift($openTags, $closingTag[1]);
                            }
                        }
                    }
                }
                $truncate = mb_substr($truncate, 0, $spacepos);
            }
        }
        $truncate .= $ending;

        if ($html) {
            foreach ($openTags as $tag) {
                $truncate .= '</'.$tag.'>';
            }
        }

        return $truncate;
    }

    /**
     * @param ServerRequestInterface $request
     *
     * @return array
     */
    abstract protected function getFeedContent(ServerRequestInterface $request);

    /**
     * @param ServerRequestInterface $request The request
     *
     * @return string 'rss' or 'atom', defaults to 'rss'.
     */
    protected function getFeedType(ServerRequestInterface $request): string
    {
        $path = strtolower($request->getUri()->getPath());

        return Str::startsWith($path, '/atom') ? 'atom' : 'rss';
    }

    /**
     * Get the "self" link of the current feed.
     * A feed's "self" link is kind of the "canonical" link of a Web page.
     * By default we use the feed's permalink, as it is a
     * unique URI for this feed, generated from its route.
     *
     * @param array  $queryParams Query parameters of the feed request.
     * @param string $feedType    Type of the current feed.
     */
    protected function getFeedSelf(array $queryParams, string $feedType): string
    {
        return $this->getPermalink($queryParams, $feedType);
    }

    /**
     * Get the Id of the current feed.
     * By default we use the feed's permalink, as it is a
     * unique URI for this feed, generated from its route.
     *
     * @param array  $queryParams Query parameters of the feed request.
     * @param string $feedType    Type of the current feed.
     */
    protected function getFeedId(array $queryParams, string $feedType): string
    {
        return $this->getPermalink($queryParams, $feedType);
    }

    /**
     * Get the permalink of the current feed.
     * It is a unique URI for this feed, generated from the current route
     * and its query parameters.
     * The permalink must not change even if the resource's name changed,
     * so it must not include the slug.
     *
     * @param array  $queryParams Query parameters of the feed request.
     * @param string $feedType    Type of the current feed.
     */
    protected function getPermalink(array $queryParams, string $feedType): string
    {
        return $this->url->to('forum')->route("feeds.$feedType.$this->routeName", $queryParams);
    }
}
