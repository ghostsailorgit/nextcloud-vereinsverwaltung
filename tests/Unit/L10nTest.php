<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../scripts/l10n.php';

/**
 * Every translatable source string (t('verein', ...), n(...), IL10N ->t()) needs a translation in each of
 * l10n/de.json, nl.json and fr.json, and the generated files must be up to date (php scripts/l10n.php build).
 * Users must never see an English text because a translation was forgotten.
 */
class L10nTest extends TestCase {
    public function testEverySourceStringIsTranslated(): void {
        foreach (\OCA\Verein\Scripts\check()['missing'] as $lang => $missing) {
            $this->assertSame([], $missing, "add these to l10n/$lang.json: " . implode(' | ', array_keys($missing)));
        }
    }

    public function testDutchAndFrenchAreShipped(): void {
        $this->assertSame(['de', 'nl', 'fr'], array_keys(\OCA\Verein\Scripts\LANGUAGES));
    }

    /** a lost or renamed %s/{name} shows the raw placeholder, a missing %2$s even makes PHP's vsprintf throw */
    public function testTranslationsKeepThePlaceholders(): void {
        $placeholders = function (string $text): array {
            preg_match_all('/%(?:\d+\$)?[sdn]|\{[a-zA-Z]+\}/', $text, $m);
            $found = array_unique($m[0]);
            sort($found);
            return $found;
        };
        // deliberate: Greeting passes last and first name, German ("du") greets by the first name (%2$s);
        // FeeRunService accepts {zeitraum} as well as {period}
        $exceptions = ['de' => ['Dear Mr %1$s,', 'Dear Ms %1$s,', 'Replaces “Membership fee …” on the fee and the direct debit. {period} is replaced by the billing period.']];
        foreach (array_keys(\OCA\Verein\Scripts\LANGUAGES) as $lang) {
            foreach (\OCA\Verein\Scripts\readLang($lang)['translations'] as $key => $value) {
                if (in_array($key, $exceptions[$lang] ?? [], true)) {
                    continue;
                }
                $forms = (array)$value;
                $sources = str_starts_with($key, '_') && str_contains($key, '_::_') ? explode('_::_', trim($key, '_')) : [$key];
                foreach ($forms as $i => $form) {
                    $this->assertSame($placeholders($sources[$i] ?? $sources[0]), $placeholders($form), "$lang: $key");
                }
            }
        }
    }

    public function testGeneratedTranslationFilesAreUpToDate(): void {
        $this->assertSame([], \OCA\Verein\Scripts\check()['outdated'], 'run: php scripts/l10n.php build');
    }

    public function testPluralTranslationsHaveBothForms(): void {
        foreach (array_keys(\OCA\Verein\Scripts\LANGUAGES) as $lang) {
            foreach (\OCA\Verein\Scripts\readLang($lang)['translations'] as $key => $value) {
                if (str_starts_with($key, '_') && str_contains($key, '_::_')) {
                    $this->assertIsArray($value, "$lang: $key");
                    $this->assertCount(2, $value, "$lang: $key");
                } else {
                    $this->assertIsString($value, "$lang: $key");
                }
            }
        }
    }

    public function testTheExtractorFindsTheKnownSourceStrings(): void {
        $keys = array_keys(\OCA\Verein\Scripts\extract());
        $this->assertContains('Payment reminders', $keys);
        $this->assertContains('_%n letter created_::_%n letters created_', $keys);
        $this->assertContains('Cancel', $keys);
    }

    /**
     * docs/GLOSSARY.md fixes one English word per concept; the words in backticks in its "Not" column and spelling
     * section must not appear in any source string (placeholders like {user} are not text and are left out).
     */
    public function testSourceStringsFollowTheGlossary(): void {
        $glossary = (string)file_get_contents(__DIR__ . '/../../docs/GLOSSARY.md');
        $forbidden = [];
        foreach (preg_split('/\R/', $glossary) as $line) {
            $cells = str_starts_with($line, '|') ? explode('|', trim($line, " |\t")) : null;
            $checked = $cells !== null && count($cells) === 3 ? $cells[2] : (str_starts_with($line, 'British spellings') || str_starts_with($line, '(checked') ? $line : '');
            if (preg_match_all('/`([^`]+)`/', $checked, $m)) {
                array_push($forbidden, ...$m[1]);
            }
        }
        $this->assertContains('fee rate', $forbidden, 'the glossary could not be read');

        $found = [];
        foreach (array_keys(\OCA\Verein\Scripts\extract()) as $key) {
            $text = preg_replace('/\{[a-zA-Z]+\}/', '', $key);
            foreach ($forbidden as $word) {
                if (preg_match('/(?<![\w-])' . preg_quote($word, '/') . '(?![\w-])/i', $text)) {
                    $found[] = "\"$word\" in: $key";
                }
            }
        }
        $this->assertSame([], $found, 'see docs/GLOSSARY.md');
    }

    public function testSourceStringsFollowTheStyleRules(): void {
        $found = [];
        foreach (array_keys(\OCA\Verein\Scripts\extract()) as $key) {
            if (str_contains($key, '...')) {
                $found[] = 'use … instead of ...: ' . $key;
            }
            if (str_contains($key, '"')) {
                $found[] = 'use “…” instead of straight quotes: ' . $key;
            }
            // amounts and dates in a fixed (German) format belong into placeholders, formatted by locale
            if (preg_match('/\d+,\d{2}\s*€|\b\d{1,2}\.\d{1,2}\.\d{4}\b/', $key)) {
                $found[] = 'formatted amount or date in the text: ' . $key;
            }
        }
        $this->assertSame([], $found);
    }
}

