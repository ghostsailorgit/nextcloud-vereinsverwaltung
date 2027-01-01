<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Verein\Service\Export;

use OCA\Verein\Db\Fee;
use OCA\Verein\L10n\DocumentL10n;
use OCA\Verein\L10n\Formats;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\FeeService;
use OCP\IL10N;

/**
 * PDF Exporter using TCPDF. The documents are written in the instance's default language (DocumentL10n), messages
 * to the person clicking (TCPDF missing) in theirs.
 */
class PdfExporter {
    /**
     * DejaVu Sans (fonts/, embedded as a subset): the built-in Helvetica only has the Latin-1 characters, so names like
     * "Łukasz" or Cyrillic ones came out as "?". Regular and bold only.
     */
    private const FONT = TcpdfLoader::FONT;

    private IL10N $l;
    private IL10N $doc;

    public function __construct(
        private ?\OCA\Verein\Service\Clock $clock = null,
        ?IL10N $l10n = null,
        ?DocumentL10n $documentL10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
        $this->doc = $documentL10n?->get() ?? $this->l;
    }

    /**
     * Create TCPDF instance with common settings
     *
     * @return TCPDF
     */
    private function createPdf() {
        $this->requireTcpdf();
        $pdf = new \TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

        // Set document properties
        $pdf->SetCreator($this->doc->t('Club Management'));
        $pdf->SetAuthor($this->doc->t('Club Management'));

        // TCPDF's own ones are only a line, and "page 1 / 2" in English
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);

        // Set margins
        $pdf->SetMargins(15, 25, 15);
        $pdf->SetAutoPageBreak(true, 15);

        // Set font
        $pdf->SetFont(self::FONT, '', 10);

        // Add first page
        $pdf->AddPage();

        return $pdf;
    }

    /**
     * A cell of a table row, its text squeezed if it is too long. Background and text are drawn one after the other:
     * TCPDF 7 paints a squeezed text in the background color when both are done at once, so it cannot be seen.
     */
    private function tableCell(\TCPDF $pdf, float $width, string $text, string $align, bool $fill): void {
        if ($fill) {
            $x = $pdf->GetX();
            $pdf->Cell($width, 6, '', 0, 0, 'L', true);
            $pdf->SetX($x);
        }
        $pdf->Cell($width, 6, $text, 1, 0, $align, false, '', 1);
    }

    /**
     * Export members as PDF
     *
     * @param array $members Array of member objects/arrays
     * @return array with keys: content, filename, mimeType
     */
    public function exportMembers(array $members): array {
        $pdf = $this->createPdf();

        // Header
        $pdf->SetFont(self::FONT, 'B', 16);
        $pdf->Cell(0, 10, $this->doc->t('Member list'), 0, 1, 'C');

        $pdf->SetFont(self::FONT, '', 9);
        $pdf->Cell(0, 5, $this->doc->t('Exported on: %s', [Formats::dateTime($this->doc, \OCA\Verein\Service\Clock::nowOf($this->clock))]), 0, 1, 'R');
        $pdf->Ln(5);

        // Table header
        $pdf->SetFont(self::FONT, 'B', 8);
        $pdf->SetFillColor(200, 220, 255);

        $w = [10, 34, 24, 24, 20, 12, 31, 20];
        $headers = ['ID', $this->doc->t('Name'), $this->doc->t('First name'), $this->doc->t('City'), $this->doc->t('Position'), $this->doc->t('Age'), $this->doc->t('Years of membership'), $this->doc->t('Status')];

        foreach ($headers as $i => $header) {
            $pdf->Cell($w[$i], 7, $header, 1, 0, 'C', true, '', 1);
        }
        $pdf->Ln();

        // Table data
        $pdf->SetFont(self::FONT, '', 9);
        $pdf->SetFillColor(240, 245, 255);

        $roles = ['member' => $this->doc->t('Member'), 'treasurer' => $this->doc->t('Treasurer'), 'admin' => $this->doc->t('Board')];
        $fill = false;
        foreach ($members as $member) {
            $m = is_array($member) ? $member : $member->jsonSerialize();

            $status = !empty($m['deceased']) ? $this->doc->t('Deceased') : (!empty($m['isFormer']) ? $this->doc->t('Former') : $this->doc->t('Active'));

            $this->tableCell($pdf, $w[0], (string)($m['id'] ?? ''), 'C', $fill);
            $this->tableCell($pdf, $w[1], mb_substr((string)($m['name'] ?? ''), 0, 24), 'L', $fill);
            $this->tableCell($pdf, $w[2], mb_substr((string)($m['firstName'] ?? ''), 0, 16), 'L', $fill);
            $this->tableCell($pdf, $w[3], mb_substr((string)($m['city'] ?? ''), 0, 16), 'L', $fill);
            $this->tableCell($pdf, $w[4], mb_substr($roles[$m['role'] ?? ''] ?? (string)($m['role'] ?? ''), 0, 12), 'C', $fill);
            $this->tableCell($pdf, $w[5], (string)($m['age'] ?? '-'), 'C', $fill);
            $this->tableCell($pdf, $w[6], (string)($m['membershipYears'] ?? '-'), 'C', $fill);
            $this->tableCell($pdf, $w[7], $status, 'C', $fill);
            $pdf->Ln();

            $fill = !$fill;
        }

        // Page number below the table
        $pdf->SetFont(self::FONT, '', 8);
        // the last page, so both numbers are known - TCPDF 7 prints the placeholders for them as they are
        $pdf->Cell(0, 10, $this->doc->t('Page %1$s of %2$s', [$pdf->getPage(), $pdf->getNumPages()]), 0, 0, 'R');

        $content = $pdf->Output('', 'S');

        return [
            'content' => $content,
            'filename' => 'members_' . \OCA\Verein\Service\Clock::nowOf($this->clock)->format('Y-m-d_His') . '.pdf',
            'mimeType' => 'application/pdf',
        ];
    }

    /**
     * Export fees as PDF
     *
     * @param Fee[] $fees
     * @param array<int, string> $names member id => name; a removed member's name is on the fee
     * @return array with keys: content, filename, mimeType
     */
    public function exportFees(array $fees, array $names): array {
        $pdf = $this->createPdf();

        // Header
        $pdf->SetFont(self::FONT, 'B', 16);
        $pdf->Cell(0, 10, $this->doc->t('Fee list'), 0, 1, 'C');

        $pdf->SetFont(self::FONT, '', 9);
        $pdf->Cell(0, 5, $this->doc->t('Exported on: %s', [Formats::dateTime($this->doc, \OCA\Verein\Service\Clock::nowOf($this->clock))]), 0, 1, 'R');
        $pdf->Ln(5);

        // Table header
        $pdf->SetFont(self::FONT, 'B', 8);
        $pdf->SetFillColor(200, 220, 255);

        $w = [12, 43, 25, 50, 23, 22];
        $headers = ['ID', $this->doc->t('Member'), $this->doc->t('Amount'), $this->doc->t('Description'), $this->doc->t('Status'), $this->doc->t('Due on')];

        foreach ($headers as $i => $header) {
            $pdf->Cell($w[$i], 7, $header, 1, 0, 'C', true, '', 1);
        }
        $pdf->Ln();

        // Table data
        $pdf->SetFont(self::FONT, '', 9);
        $pdf->SetFillColor(240, 245, 255);

        $fill = false;
        foreach ($fees as $fee) {
            $this->tableCell($pdf, $w[0], (string)$fee->getId(), 'C', $fill);
            $this->tableCell($pdf, $w[1], mb_substr($names[$fee->getMemberId()] ?? $fee->getMemberName() ?? '#' . $fee->getMemberId(), 0, 35), 'L', $fill);
            $this->tableCell($pdf, $w[2], Formats::money($this->doc, $fee->getAmount()), 'R', $fill);
            $this->tableCell($pdf, $w[3], mb_substr($fee->getDescription() ?? '', 0, 40), 'L', $fill);
            $this->tableCell($pdf, $w[4], FeeService::statusLabel($fee->getStatus(), $this->doc), 'C', $fill);
            $this->tableCell($pdf, $w[5], $fee->getDueDate() === '' ? '-' : Formats::date($this->doc, $fee->getDueDate()), 'C', $fill);
            $pdf->Ln();

            $fill = !$fill;
        }

        // Page number below the table
        $pdf->SetFont(self::FONT, '', 8);
        // the last page, so both numbers are known - TCPDF 7 prints the placeholders for them as they are
        $pdf->Cell(0, 10, $this->doc->t('Page %1$s of %2$s', [$pdf->getPage(), $pdf->getNumPages()]), 0, 0, 'R');

        $content = $pdf->Output('', 'S');

        return [
            'content' => $content,
            'filename' => 'fees_' . \OCA\Verein\Service\Clock::nowOf($this->clock)->format('Y-m-d_His') . '.pdf',
            'mimeType' => 'application/pdf',
        ];
    }

    /**
     * One dunning letter per page (DunningService::letters()), laid out for a DIN A4 window envelope
     * (address field 20 mm from the left, 45 mm from the top).
     *
     * @param array $data see DunningService::letters()
     * @return array with keys: content, filename, mimeType
     */
    public function exportDunningLetters(array $data): array {
        $this->requireTcpdf();
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator($this->doc->t('Club Management'));
        $pdf->SetAuthor($data['club']['name']);
        $pdf->SetTitle($this->doc->t('Reminder letters'));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(25, 20, 20);
        $pdf->SetAutoPageBreak(true, 20);

        $sender = implode(' · ', array_merge([$data['club']['name']], $data['club']['address']));
        $money = fn (float $v): string => Formats::money($this->doc, $v);

        foreach ($data['letters'] as $letter) {
            $pdf->AddPage();

            // sender line and address field of the window envelope
            $pdf->SetXY(20, 45);
            $pdf->SetFont(self::FONT, '', 7);
            $pdf->Cell(85, 4, $sender, 'B', 1);
            $pdf->SetFont(self::FONT, '', 10);
            $pdf->SetX(20);
            $pdf->MultiCell(85, 5, implode("\n", $letter['address']), 0, 'L', false, 1);

            $pdf->SetXY(125, 50);
            $pdf->Cell(60, 5, $data['date'], 0, 1, 'R');

            $pdf->SetXY(25, 100);
            $pdf->SetFont(self::FONT, 'B', 12);
            $pdf->Cell(0, 7, $letter['title'] . ' – ' . $data['club']['name'], 0, 1);
            $pdf->Ln(4);

            $pdf->SetFont(self::FONT, '', 10);
            $pdf->MultiCell(0, 5, $letter['greeting'], 0, 'L', false, 1);
            $pdf->Ln(2);
            $texts = $this->dunningLetterTexts($data, $letter);
            $pdf->MultiCell(0, 5, $texts['intro'], 0, 'L', false, 1);
            $pdf->Ln(3);

            $pdf->SetFont(self::FONT, 'B', 10);
            $pdf->Cell(95, 6, $this->doc->t('Fee'), 'B', 0);
            $pdf->Cell(35, 6, $this->doc->t('due since'), 'B', 0);
            $pdf->Cell(0, 6, $this->doc->t('Amount'), 'B', 1, 'R');
            $pdf->SetFont(self::FONT, '', 10);
            foreach ($letter['fees'] as $fee) {
                $pdf->Cell(95, 6, (string)$fee['text'], 0, 0);
                $pdf->Cell(35, 6, (string)$fee['dueDate'], 0, 0);
                $pdf->Cell(0, 6, $money((float)$fee['amount']), 0, 1, 'R');
            }
            $pdf->SetFont(self::FONT, 'B', 10);
            $pdf->Cell(130, 7, $this->doc->t('Amount outstanding'), 'T', 0);
            $pdf->Cell(0, 7, $money((float)$letter['total']), 'T', 1, 'R');
            $pdf->Ln(4);

            $pdf->SetFont(self::FONT, '', 10);
            $pdf->MultiCell(0, 5, $texts['pay'], 0, 'L', false, 1);
            $pdf->Ln(3);
            $pdf->MultiCell(0, 5, $texts['closing'], 0, 'L', false, 1);
            $pdf->Ln(6);
            $pdf->MultiCell(0, 5, $texts['regards'], 0, 'L', false, 1);
        }

        return [
            'content' => $pdf->Output('', 'S'),
            'filename' => $this->doc->t('reminder-letters_%s.pdf', [\OCA\Verein\Service\Clock::todayOf($this->clock)]),
            'mimeType' => 'application/pdf',
        ];
    }

    /**
     * The membership confirmation as a letter: the club's text (WelcomeMailService), the logo top right when there is one.
     *
     * @param array{club: string, clubAddress: string[], address: string[], date: string, subject: string, paragraphs: string[], logo: ?string, fileName: string} $data
     * @return array{content: string, filename: string, mimeType: string}
     */
    public function membershipConfirmation(array $data): array {
        $this->requireTcpdf();
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator($this->doc->t('Club Management'));
        $pdf->SetAuthor($data['club']);
        $pdf->SetTitle($data['subject']);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(25, 20, 20);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->AddPage();

        if ($data['logo'] !== null) {
            try {
                // fitted into 60 x 25 mm at the top right, proportions kept
                $pdf->Image('@' . $data['logo'], 130, 12, 60, 25, '', '', '', true, 300, '', false, false, 0, 'RT');
            } catch (\Throwable $e) {
                // an image TCPDF cannot read: the letter without it
            }
        }

        $pdf->SetXY(20, 45);
        $pdf->SetFont(self::FONT, '', 7);
        $pdf->Cell(85, 4, implode(' · ', array_merge([$data['club']], $data['clubAddress'])), 'B', 1);
        $pdf->SetFont(self::FONT, '', 10);
        $pdf->SetX(20);
        $pdf->MultiCell(85, 5, implode("\n", $data['address']), 0, 'L', false, 1);

        $pdf->SetXY(125, 50);
        $pdf->Cell(60, 5, $data['date'], 0, 1, 'R');

        $pdf->SetXY(25, 100);
        $pdf->SetFont(self::FONT, 'B', 12);
        $pdf->MultiCell(0, 7, $data['subject'], 0, 'L', false, 1);
        $pdf->Ln(4);
        $pdf->SetFont(self::FONT, '', 10);
        foreach ($data['paragraphs'] as $paragraph) {
            if (trim($paragraph) === '') {
                continue;
            }
            $pdf->MultiCell(0, 5, $paragraph, 0, 'L', false, 1);
            $pdf->Ln(3);
        }

        return ['content' => $pdf->Output('', 'S'), 'filename' => $data['fileName'], 'mimeType' => 'application/pdf'];
    }

    /**
     * The paragraphs of a reminder letter, in the document language - shared by the PDF and the email
     * (DunningMailService), so both say exactly the same.
     *
     * @param array $data DunningService::letters()
     * @param array $letter one of $data['letters']
     * @return array{intro: string, pay: string, closing: string, regards: string}
     */
    public function dunningLetterTexts(array $data, array $letter): array {
        if ($data['account'] !== null) {
            $pay = $this->doc->t('Please transfer the amount by %s to the club\'s bank account:', [$data['deadline']]) . "\n"
                . $this->doc->t('Account holder: %s', [$data['club']['name']]) . "\n"
                . 'IBAN: ' . trim(chunk_split((string)$data['account']['iban'], 4, ' ')) . "\n"
                . ((string)($data['account']['bic'] ?? '') !== '' ? 'BIC: ' . $data['account']['bic'] . "\n" : '')
                . $this->doc->t('Payment reference: %s', [$letter['reference']]);
        } else {
            $pay = $this->doc->t('Please pay the amount by %s. The board can give you the bank details.', [$data['deadline']]);
        }
        return [
            'intro' => $this->dunningText((int)$letter['level'], $data['deadline']),
            'pay' => $pay,
            'closing' => $this->doc->t('If you have transferred the amount in the meantime, please disregard this letter. If you have any questions, please contact the board.'),
            'regards' => $this->doc->t('Kind regards

The board
%s', [$data['club']['name']]),
        ];
    }

    private function dunningText(int $level, string $deadline): string {
        return match ($level) {
            1 => $this->doc->t('Perhaps this has escaped your attention: we have not yet received payment for the following membership fees. Please pay the outstanding amount by %s.', [$deadline]),
            2 => $this->doc->t('Unfortunately, despite our payment reminder, we have not yet received payment for the following membership fees. Please pay the outstanding amount by %s at the latest.', [$deadline]),
            default => $this->doc->t('Despite a payment reminder and a second reminder, the following membership fees are still outstanding. This is our final request to pay the amount by %s at the latest. Otherwise the board reserves the right to take further steps in accordance with the club\'s statutes.', [$deadline]),
        };
    }

    private function requireTcpdf(): void {
        if (!TcpdfLoader::load()) {
            throw new \OCA\Verein\Exception\DependencyMissingException($this->l->t('PDF export is not available: the TCPDF library is missing on the server. Please ask the administrator to install the app from the release archive or to run %s in the app folder.', ['"composer install --no-dev"']));
        }
    }
}
