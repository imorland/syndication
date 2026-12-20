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

use DOMDocument;
use IanM\FlarumFeeds\Xml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class XmlTest extends TestCase
{
    public static function texts(): array
    {
        return [
            'plain'                => ['Tom & Jerry <b>', 'Tom & Jerry <b>'],
            'terminators'          => [']]>a]]>]]>', ']]>a]]>]]>'],
            'trailing bracket'     => ['ends with ]]', 'ends with ]]'],
            'forbidden characters' => ["a\x00b\x08c\x1Fd\tok\n", "abcd\tok\n"],
            'non-ASCII'            => ['Café ☕ 😀', 'Café ☕ 😀'],
            'null'                 => [null, ''],
        ];
    }

    #[Test]
    #[DataProvider('texts')]
    public function cdata_always_parses_back_to_the_text(?string $text, string $expected): void
    {
        $document = new DOMDocument();

        $this->assertTrue(@$document->loadXML('<x>'.Xml::cdata($text).'</x>'));
        $this->assertSame($expected, $document->documentElement->textContent);
    }

    #[Test]
    public function cdata_keeps_the_valid_text_around_invalid_utf8(): void
    {
        $document = new DOMDocument();

        $this->assertTrue(@$document->loadXML('<x>'.Xml::cdata("caf\xC3 ok").'</x>'));
        $this->assertStringStartsWith('caf', $document->documentElement->textContent);
        $this->assertStringEndsWith(' ok', $document->documentElement->textContent);
    }
}
