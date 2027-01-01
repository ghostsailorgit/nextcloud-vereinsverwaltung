<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Fee;
use OCA\Verein\Service\Export\PdfExporter;
use OCA\Verein\Service\Export\TcpdfLoader;
use PHPUnit\Framework\TestCase;

/** What is drawn on the pages, not only that there is a PDF: TCPDF 7 gets some of it wrong without any error. */
class PdfExporterTest extends TestCase {
    private const LONG_NAME = 'Muster-Beispielhausen-Nord';

    protected function setUp(): void {
        if (!TcpdfLoader::load()) {
            $this->markTestSkipped('TCPDF not installed');
        }
    }

    /** @return array{0: string, 1: string}[] text and its fill color, in the order drawn */
    private function drawnTexts(string $pdf): array {
        $texts = [];
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream);
            if ($content === false || !str_contains($content, ' Tj')) {
                continue;
            }
            $color = '';
            $saved = [];
            preg_match_all('/([\d.]+ [\d.]+ [\d.]+) rg\b|\((?:\\\\.|[^\\\\)])*\) Tj|(?<=\s)[qQ](?=\s)/s', $content, $tokens, PREG_SET_ORDER);
            foreach ($tokens as $token) {
                if ($token[0] === 'q') {
                    $saved[] = $color;
                } elseif ($token[0] === 'Q') {
                    $color = array_pop($saved) ?? '';
                } elseif (isset($token[1])) {
                    $color = $token[1];
                } else {
                    // glyph numbers of two bytes; in DejaVu Sans the ASCII characters start at 3 with the space
                    $glyphs = unpack('n*', stripcslashes(substr($token[0], 1, -4))) ?: [];
                    $texts[] = [implode('', array_map(fn (int $g) => $g < 98 ? chr($g + 29) : '?', $glyphs)), $color];
                }
            }
        }
        return $texts;
    }

    /** @return array<string, mixed>[] enough for a second page, every name too long for its column */
    private function members(): array {
        return array_map(fn (int $i) => ['id' => $i, 'name' => self::LONG_NAME, 'firstName' => 'Kim', 'city' => 'Musterstadt'], range(1, 45));
    }

    private static function fee(int $memberId): Fee {
        $fee = new Fee();
        $fee->setId($memberId);
        $fee->setMemberId($memberId);
        $fee->setAmount(12.5);
        $fee->setDueDate('2027-01-31');
        return $fee;
    }

    public function testTheFeeListNamesTheMembers(): void {
        $removed = self::fee(8);
        $removed->setMemberName('Erika Muster');

        $texts = array_column($this->drawnTexts((new PdfExporter())->exportFees([self::fee(7), $removed], [7 => 'Kim Muster'])['content']), 0);

        $this->assertContains('Kim Muster', $texts);
        $this->assertContains('Erika Muster', $texts);
    }

    public function testSqueezedTextIsVisibleInEveryRow(): void {
        $texts = $this->drawnTexts((new PdfExporter())->exportMembers($this->members())['content']);

        $names = array_filter($texts, fn (array $t) => str_starts_with(self::LONG_NAME, $t[0]) && strlen($t[0]) > 10);
        $this->assertCount(45, $names);
        // in the shaded rows TCPDF 7 drew them in the color of the background
        $this->assertSame(['0.000000 0.000000 0.000000'], array_values(array_unique(array_column($names, 1))));
    }

    public function testThePageNumberIsFilledInAndTheOnlyOne(): void {
        foreach ([
            (new PdfExporter())->exportMembers($this->members()),
            (new PdfExporter())->exportFees(array_map(self::fee(...), range(1, 45)), []),
        ] as $file) {
            $texts = array_column($this->drawnTexts($file['content']), 0);

            $this->assertContains('Page 2 of 2', $texts);
            // no placeholders like {nb}, and not TCPDF's own footer "page 1 / 2"
            $this->assertSame([], array_values(preg_grep('/[{}]|^page| \/ /', $texts)));
        }
    }

    public function testTheLibrariesComeWithoutComposersAutoloader(): void {
        // Composer's autoloader would map OCP\ to the stubs of the unit tests in a development checkout
        $code = 'require "lib/Service/Export/TcpdfLoader.php"; OCA\Verein\Service\Export\TcpdfLoader::load();'
            . ' $pdf = new TCPDF(); $pdf->AddPage(); $pdf->Cell(0, 6, "Muster"); echo substr($pdf->Output("", "S"), 0, 4);'
            . ' echo class_exists("Composer\\Autoload\\ClassLoader", false) ? " composer" : "";';
        $output = shell_exec('cd ' . escapeshellarg(dirname(__DIR__, 2)) . ' && ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1');

        $this->assertSame('%PDF', $output);
    }
}
