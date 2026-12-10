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

namespace IanM\FlarumFeeds\Listener;

use Flarum\Foundation\Config;
use Flarum\Frontend\Document;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AddClientLinks
{
    private const CONTENT_TYPES = [
        'rss'  => 'application/rss+xml',
        'atom' => 'application/atom+xml',
    ];

    /**
     * @var TranslatorInterface
     */
    private $translator;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var SettingsRepositoryInterface
     */
    private $settings;

    public function __construct(Config $config, TranslatorInterface $translator, SettingsRepositoryInterface $settings)
    {
        $this->config = $config;
        $this->translator = $translator;
        $this->settings = $settings;
    }

    public function __invoke(Document $view, ServerRequestInterface $request)
    {
        $format = $this->settings->get('ianm-syndication.plugin.forum-format');
        $format = is_string($format) && isset(self::CONTENT_TYPES[$format]) ? $format : 'atom';

        $this->addFeed($view, $format, '', $this->translator->trans('ianm-syndication.forum.autodiscovery.forum_activity'));
        $this->addFeed($view, $format, '/discussions', $this->translator->trans('ianm-syndication.forum.autodiscovery.forum_new_discussions'));

        $path = $request->getUri()->getPath();
        $route = $request->getAttribute('routeName');

        // TODO use reverse routing
        if (class_exists(Tag::class) && $route === 'tag') {
            // TODO use real tag name
            $tag_name = str_replace('/t/', '', $path);

            $this->addFeed($view, $format, $path, $this->translator->trans('ianm-syndication.forum.autodiscovery.tag_activity', ['{tag}' => $tag_name]));
            $this->addFeed($view, $format, $path.'/discussions', $this->translator->trans('ianm-syndication.forum.autodiscovery.tag_new_discussions', ['{tag}' => $tag_name]));
        } elseif ($route === 'discussion') {
            // Removes the post number (if any). Reverse routing would be better.
            $path_parts = explode('/', $path);

            // TODO add discussion name?
            $this->addFeed($view, $format, '/d/'.$path_parts[2], $this->translator->trans('ianm-syndication.forum.autodiscovery.discussion_last_posts'));
        } elseif ($route === 'user') {
            $username = Arr::get($request->getQueryParams(), 'username');

            $this->addFeed($view, $format, "/u/$username/posts", $this->translator->trans('ianm-syndication.forum.autodiscovery.user_last_posts'));
        }
    }

    private function addFeed(Document $view, string $format, string $path, string $title): void
    {
        $view->head[] = '<link rel="alternate" type="'.self::CONTENT_TYPES[$format].'" title="'.$title.'" href="'.$this->config->url().'/'.$format.$path.'" />';
    }
}
