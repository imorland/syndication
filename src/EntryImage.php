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

namespace IanM\FlarumFeeds;

use DOMDocument;
use DOMElement;
use DOMXPath;

final class EntryImage
{
    private const TYPES = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg'  => 'image/svg+xml',
    ];

    // Emoji and mention icons are decoration, and spoilers must stay hidden.
    private const CANDIDATES = '//img[not(contains(concat(" ", normalize-space(@class), " "), " emoji "))]'
        .'[not(contains(concat(" ", normalize-space(@class), " "), " IconImage "))]'
        .'[not(ancestor::details)][not(ancestor::*[contains(concat(" ", normalize-space(@class), " "), " spoiler ")])]';

    private function __construct(public readonly string $url, public readonly ?string $type)
    {
    }

    /**
     * @param string $baseUrl The forum's base URL, which relative sources resolve against.
     */
    public static function first(string $html, string $baseUrl): ?self
    {
        if (stripos($html, '<img') === false) {
            return null;
        }

        $document = new DOMDocument();
        // The meta tag makes libxml read the fragment as UTF-8 rather than Latin-1.
        $document->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        /** @var DOMElement $img */
        foreach ((new DOMXPath($document))->query(self::CANDIDATES) as $img) {
            $url = self::absolute(trim($img->getAttribute('src')), $baseUrl);

            if ($url !== null) {
                return new self($url, self::TYPES[strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))] ?? null);
            }
        }

        return null;
    }

    private static function absolute(string $src, string $baseUrl): ?string
    {
        $base = parse_url($baseUrl);
        $scheme = $base['scheme'] ?? 'https';

        if (str_starts_with($src, '//')) {
            $url = $scheme.':'.$src;
        } elseif ($src === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $src)) {
            $url = $src;
        } elseif (str_starts_with($src, '/')) {
            $url = $scheme.'://'.($base['host'] ?? '').(isset($base['port']) ? ':'.$base['port'] : '').$src;
        } else {
            $url = rtrim($baseUrl, '/').'/'.$src;
        }

        // parse_url() also rejects ports outside 0-65535.
        $parts = parse_url($url);

        return $parts && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) && !empty($parts['host']) ? $url : null;
    }
}
