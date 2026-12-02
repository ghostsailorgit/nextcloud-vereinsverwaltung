<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Registrations in appinfo/info.xml that nothing else would notice before a real Nextcloud runs the app.
 */
class AppInfoTest extends TestCase {
    private function info(): \SimpleXMLElement {
        $xml = simplexml_load_file(dirname(__DIR__, 2) . '/appinfo/info.xml');
        $this->assertNotFalse($xml);
        return $xml;
    }

    public function testTheClubAddressBookIsRegisteredWithTheDavApp(): void {
        $info = $this->info();
        $this->assertSame(
            ['OCA\\Verein\\Contacts\\ClubAddressBookProvider'],
            array_map('strval', iterator_to_array($info->sabre->{'address-book-plugins'}->plugin, false))
        );
        // OCA\DAV\AppInfo\PluginManager skips the <sabre> entries of every app that is not of type "dav":
        // without it the provider class is never asked and the address book silently does not appear
        $this->assertTrue(isset($info->types->dav), 'info.xml must declare <types><dav/></types>');
        $this->assertTrue(class_exists(\OCA\Verein\Contacts\ClubCards::class));
        $this->assertFileExists(dirname(__DIR__, 2) . '/lib/Contacts/ClubAddressBookProvider.php');
    }
}
