<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Verein\Service\Export;

use Exception;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;

/**
 * CSV Exporter - UTF-8 with BOM for Excel compatibility
 */
class CsvExporter {
    private IL10N $l;

    public function __construct(?IL10N $l10n = null) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /**
     * Export data as CSV
     *
     * @param array $data Array of arrays to export
     * @param array $headers Column headers
     * @param string $filename Filename for download (without extension)
     * @return array with keys: content, filename, mimeType
     */
    public function export(array $data, array $headers, string $filename): array {
        // UTF-8 BOM for Excel compatibility
        $csv = "\xEF\xBB\xBF"; // UTF-8 BOM

        // Add header row
        $csv .= $this->escapeLine($headers);

        // Add data rows
        foreach ($data as $row) {
            $csv .= $this->escapeLine($row);
        }

        return [
            'content' => $csv,
            'filename' => $filename . '.csv',
            'mimeType' => 'text/csv; charset=utf-8',
        ];
    }

    /**
     * Escape CSV line and return with newline
     *
     * @param array $fields
     * @return string
     */
    private function escapeLine(array $fields): string {
        $line = [];

        foreach ($fields as $field) {
            // Convert to string
            $field = (string)$field;

            // Spreadsheet formula injection: text that Excel/LibreOffice would run as a
            // formula (names, addresses and notes are typed in by members' managers)
            if (preg_match('/^[=+\-@\t\r]/', $field) === 1 && !is_numeric($field)) {
                $field = "'" . $field;
            }

            // Escape quotes by doubling them
            $field = str_replace('"', '""', $field);

            // Wrap in quotes if contains semicolon, newline, or quote
            if (strpos($field, ';') !== false || strpos($field, "\n") !== false || strpos($field, "\r") !== false || strpos($field, '"') !== false) {
                $field = '"' . $field . '"';
            }

            $line[] = $field;
        }

        // Join with semicolon (common in Europe)
        return implode(';', $line) . "\n";
    }

    /**
     * Format members data for export
     *
     * @param array $members Array of member objects/arrays
     * @return array with headers and formatted data
     */
    public function formatMembers(array $members): array {
        $headers = [
            'ID',
            $this->l->t('Member number'),
            $this->l->t('Title'),
            $this->l->t('First name'),
            $this->l->t('Name'),
            $this->l->t('Street'),
            $this->l->t('Postal code'),
            $this->l->t('City'),
            $this->l->t('Email'),
            $this->l->t('Phone'),
            $this->l->t('Gender'),
            $this->l->t('Position'),
            $this->l->t('Office'),
            'IBAN',
            'BIC',
            $this->l->t('Mandate reference'),
            $this->l->t('Date of signature'),
            $this->l->t('Date of birth'),
            $this->l->t('Age'),
            $this->l->t('Date joined'),
            $this->l->t('Member since (years)'),
            $this->l->t('Date left'),
            $this->l->t('Founding member'),
            $this->l->t('Fee-exempt in the year joined'),
            $this->l->t('Honorary member'),
            $this->l->t('Pays the fee voluntarily'),
            $this->l->t('SEPA mandate on paper'),
            $this->l->t('Deceased'),
            $this->l->t('Created on'),
        ];

        $yes = $this->l->t('Yes');
        $no = $this->l->t('No');
        // stored values are internal ids; the export shows (and the import accepts) the labels
        $salutations = ['Herr' => $this->l->t('Mr'), 'Frau' => $this->l->t('Ms'), 'Divers' => $this->l->t('Mx'), 'Firma' => $this->l->t('Company')];
        $roles = ['member' => $this->l->t('Member'), 'treasurer' => $this->l->t('Treasurer'), 'admin' => $this->l->t('Board')];
        $data = [];
        foreach ($members as $member) {
            $m = is_array($member) ? $member : $member->jsonSerialize();

            $data[] = [
                $m['id'] ?? '',
                $m['memberNumber'] ?? '',
                $salutations[$m['salutation'] ?? ''] ?? ($m['salutation'] ?? ''),
                $m['firstName'] ?? '',
                $m['name'] ?? '',
                $m['street'] ?? '',
                $m['postalCode'] ?? '',
                $m['city'] ?? '',
                $m['email'] ?? '',
                $m['phone'] ?? '',
                $m['gender'] ?? '',
                $roles[$m['role'] ?? ''] ?? ($m['role'] ?? ''),
                $m['office'] ?? '',
                $m['iban'] ?? '',
                $m['bic'] ?? '',
                $m['mandateReference'] ?? '',
                $m['mandateDate'] ?? '',
                $m['birthDate'] ?? '',
                $m['age'] ?? '',
                $m['joinDate'] ?? '',
                $m['membershipYears'] ?? '',
                // "unknown" round-trips: the import reads it back as left at an unknown date
                !empty($m['leaveUnknown']) && empty($m['leaveDate']) ? $this->l->t('unknown') : ($m['leaveDate'] ?? ''),
                !empty($m['foundingMember']) ? $yes : $no,
                !empty($m['feeExemptJoinYear']) ? $yes : $no,
                !empty($m['honoraryMember']) ? $yes : $no,
                !empty($m['honoraryPaysFee']) ? $yes : $no,
                !empty($m['mandateOnPaper']) ? $yes : $no,
                !empty($m['deceased']) ? $yes : $no,
                $m['createdAt'] ?? ($m['created_at'] ?? ''),
            ];
        }

        return [
            'headers' => $headers,
            'data' => $data,
        ];
    }

    /**
     * Format fees data for export
     *
     * @param array $fees Array of fee objects/arrays
     * @return array with headers and formatted data
     */
    public function formatFees(array $fees): array {
        $headers = [
            'ID',
            $this->l->t('Member ID'),
            $this->l->t('Member'),
            $this->l->t('Amount'),
            $this->l->t('Period'),
            $this->l->t('Status'),
            $this->l->t('Created on'),
        ];

        $data = [];
        foreach ($fees as $fee) {
            // Handle both array and object formats
            $id = is_array($fee) ? ($fee['id'] ?? '') : $fee->getId();
            $memberId = is_array($fee) ? ($fee['member_id'] ?? '') : $fee->getMemberId();
            $memberName = is_array($fee) ? ($fee['member_name'] ?? '') : '';
            $amount = is_array($fee) ? ($fee['amount'] ?? '') : $fee->getAmount();
            $period = is_array($fee) ? ($fee['period'] ?? '') : '';
            $status = is_array($fee) ? ($fee['status'] ?? '') : $fee->getStatus();
            $createdAt = is_array($fee) ? ($fee['created_at'] ?? '') : $fee->getCreatedAt();

            $data[] = [
                $id ?? '',
                $memberId ?? '',
                $memberName ?? '',
                $amount ?? '',
                $period ?? '',
                $status ?? '',
                $createdAt ?? '',
            ];
        }

        return [
            'headers' => $headers,
            'data' => $data,
        ];
    }
}
