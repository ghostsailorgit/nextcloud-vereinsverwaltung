# API-Übersicht

*Diese Datei wird aus `appinfo/routes.php` und den `#[RequirePermission]`-Attributen erzeugt (`php scripts/ApiDocs.php`); ein Test stellt sicher, dass sie aktuell ist. Nicht von Hand ändern.*

Alle Adressen liegen unter `/index.php/apps/verein`. Anfragen brauchen eine angemeldete Nextcloud-Sitzung (oder Basic-Auth mit einem App-Passwort) und für schreibende Anfragen das CSRF-Token (`requesttoken`-Header). Vereinsbezogene Endpunkte erwarten den Parameter `clubId`; das Recht wird für genau diesen Verein geprüft. Fehler kommen als JSON `{"status":"error","message":"…"}` mit dem passenden HTTP-Status (400 ungültige Eingabe, 403 fehlendes Recht, 404 nicht gefunden, 412 inzwischen geändert, 503 fehlende Server-Voraussetzung, 500 unerwarteter Fehler).

**Mitglieder ändern:** `PUT /members/{id}` ersetzt alle Felder (nicht gesendete werden geleert bzw. auf den Standard gesetzt). Nur das Austrittsdatum ändert `PUT /members/{id}/leave-date` mit `leaveDate` (JJJJ-MM-TT, leer = kein Austrittsdatum; optional `leaveUnknown=1` bei leerem Datum); alles andere bleibt, es wird nichts gelöscht oder deaktiviert. `GET /members/{id}` liefert die Revision im `ETag`-Header (und als Feld `revision`); wer sie bei einer Änderung als `If-Match` mitschickt, bekommt 412, falls das Mitglied inzwischen geändert wurde, und es wird nichts geschrieben. Die eigenen Felder des Vereins zählen nicht zur Revision.

## Oberfläche

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/` | angemeldet (nur eigene Daten) |

## Vereine, Bankkonten, Beitragskategorien

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/clubs` | angemeldet (nur eigene Daten) |
| POST | `/clubs` | Nextcloud-Administrator |
| PUT | `/clubs/{clubId}` | `verein.club.manage` |
| DELETE | `/clubs/{clubId}` | Nextcloud-Administrator |
| PUT | `/clubs/{clubId}/role-mapping` | `verein.role.manage` |
| PUT | `/clubs/{clubId}/account-group` | Nextcloud-Administrator |
| POST | `/clubs/{clubId}/fee-rates` | `verein.club.manage` |
| PUT | `/clubs/{clubId}/fee-rates/{rateId}` | `verein.club.manage` |
| DELETE | `/clubs/{clubId}/fee-rates/{rateId}` | `verein.club.manage` |
| POST | `/clubs/{clubId}/accounts` | `verein.club.manage` |
| PUT | `/clubs/{clubId}/accounts/{accountId}` | `verein.club.manage` |
| DELETE | `/clubs/{clubId}/accounts/{accountId}` | `verein.club.manage` |

## Sicherungen

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/backups` | `verein.backup.restore` (übergreifend) |
| POST | `/backups` | `verein.backup.restore` (übergreifend) |
| POST | `/backups/{name}/preview` | `verein.backup.restore` (übergreifend) |
| POST | `/backups/{name}/restore` | `verein.backup.restore` (übergreifend) |
| POST | `/backup-upload/preview` | `verein.backup.restore` (übergreifend) |
| POST | `/backup-upload/restore` | `verein.backup.restore` (übergreifend) |
| GET | `/backups/{name}` | `verein.backup.restore` (übergreifend) |

## Online-Zahlung: Mollie-Zugang

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/clubs/{clubId}/mollie` | `verein.club.manage` |
| PUT | `/clubs/{clubId}/mollie` | `verein.club.manage` |
| DELETE | `/clubs/{clubId}/mollie` | `verein.club.manage` |
| POST | `/clubs/{clubId}/mollie/discard-links` | `verein.club.manage` |

## Donation

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/donations` | `verein.finance.read` |

## Online-Zahlung: Zahlungslinks

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/payment-links` | `verein.finance.write` |
| POST | `/payment-links` | `verein.finance.write` |
| POST | `/payment-links/check` | `verein.finance.write` |
| DELETE | `/payment-links/{id}` | `verein.finance.write` |
| POST | `/payment-links/{id}/resolve` | `verein.finance.write` |

## Meine Daten (Selbstauskunft)

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/me` | angemeldet (nur eigene Daten) |
| GET | `/me/export` | angemeldet (nur eigene Daten) |

## MePayment

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/me/payments` | angemeldet (nur eigene Daten) |
| POST | `/me/payments/fees/{feeId}` | angemeldet (nur eigene Daten) |
| POST | `/me/payments/renew` | angemeldet (nur eigene Daten) |
| POST | `/me/payments/donate` | angemeldet (nur eigene Daten) |
| POST | `/me/payments/check` | angemeldet (nur eigene Daten) |

## Mitglieder

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/members` | `verein.member.view` |
| GET | `/members/lookup` | `verein.member.manage` |
| GET | `/members/users` | `verein.member.manage` |
| POST | `/memberships` | `verein.member.manage` |
| POST | `/members/bulk` | `verein.member.manage` |
| POST | `/members` | `verein.member.manage` |
| GET | `/members/{id}` | `verein.member.view` |
| PUT | `/members/{id}` | `verein.member.manage` |
| DELETE | `/members/{id}` | `verein.member.manage` |
| POST | `/members/{id}/welcome-mail` | `verein.member.manage` |
| GET | `/members/{id}/welcome-pdf` | `verein.member.manage` |
| PUT | `/members/{id}/leave-date` | `verein.member.manage` |
| POST | `/members/{id}/deactivate` | `verein.role.manage` |
| POST | `/members/{id}/activate` | `verein.role.manage` |
| POST | `/members/{id}/anonymize` | `verein.role.manage` |
| GET | `/members/{id}/export` | `verein.member.view` |

## Mitgliederimport (CSV)

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| POST | `/members/import/preview` | `verein.member.manage` |
| POST | `/members/import` | `verein.member.manage` |

## Mitgliedsfotos

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/members/{id}/photo` | `verein.member.view` |
| POST | `/members/{id}/photo` | `verein.member.manage` |
| DELETE | `/members/{id}/photo` | `verein.member.manage` |
| PUT | `/members/{id}/photo/address-book` | `verein.member.manage` |

## Beiträge (Finanzen)

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/finance` | `verein.finance.read` |
| POST | `/finance/mark-paid` | `verein.finance.write` |
| POST | `/finance/flag-overdue` | `verein.finance.write` |
| POST | `/finance` | `verein.finance.write` |
| PUT | `/finance/{id}` | `verein.finance.write` |
| DELETE | `/finance/{id}` | `verein.finance.delete` |

## CustomField

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/custom-fields` | `verein.member.view` |
| POST | `/custom-fields` | `verein.club.manage` |
| PUT | `/custom-fields/{id}` | `verein.club.manage` |
| DELETE | `/custom-fields/{id}` | `verein.club.manage` |
| GET | `/custom-sections` | `verein.club.manage` |
| POST | `/custom-sections` | `verein.club.manage` |
| PUT | `/custom-sections/{id}` | `verein.club.manage` |
| DELETE | `/custom-sections/{id}` | `verein.club.manage` |

## ClubGroup

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/groups` | `verein.member.view` |
| POST | `/groups` | `verein.member.manage` |
| PUT | `/groups/{id}` | `verein.member.manage` |
| DELETE | `/groups/{id}` | `verein.member.manage` |
| GET | `/groups/nextcloud` | `verein.club.manage` |
| PUT | `/groups/{id}/nextcloud` | `verein.club.manage` |
| GET | `/groups/{id}/members` | `verein.member.view` |
| POST | `/groups/{id}/members` | `verein.member.manage` |
| PUT | `/group-members/{periodId}` | `verein.member.manage` |
| DELETE | `/group-members/{periodId}` | `verein.member.manage` |

## AssociationReport

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/association-report` | `verein.member.view` |
| POST | `/association-report/xml` | `verein.member.view` |

## Beitragslauf

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| POST | `/fee-run/preview` | `verein.finance.write` |
| POST | `/fee-run` | `verein.finance.write` |

## Mahnwesen

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| POST | `/dunning/preview` | `verein.finance.write` |
| POST | `/dunning` | `verein.finance.write` |
| GET | `/dunning/letters` | `verein.finance.write` |
| POST | `/dunning/send` | `verein.finance.write` |

## SEPA-Lastschrift

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| POST | `/sepa/export` | `verein.sepa.export` |
| POST | `/sepa/preview` | `verein.sepa.export` |
| POST | `/sepa/booking-summary` | `verein.sepa.export` |
| POST | `/sepa/notice` | `verein.sepa.export` |
| GET | `/sepa/collections` | `verein.sepa.export` |
| POST | `/sepa/collections/{id}/close` | `verein.sepa.export` |

## Export (CSV/PDF)

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/export/members/csv` | `verein.member.view` |
| GET | `/export/members/pdf` | `verein.member.view` |
| GET | `/export/fees/csv` | `verein.finance.read` |
| GET | `/export/fees/pdf` | `verein.finance.read` |

## Statistik

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/statistics/members` | `verein.member.view` |
| GET | `/statistics/fees` | `verein.finance.read` |

## Änderungsprotokoll

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/audit-log` | `verein.audit.view` |

## Rollen und Rechte

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/roles` | `verein.role.manage` (übergreifend) |
| POST | `/roles` | Nextcloud-Administrator |
| GET | `/roles/search-users` | `verein.role.manage` (übergreifend) |
| GET | `/roles/assignments` | `verein.role.manage` |
| POST | `/roles/users` | `verein.role.manage` |
| DELETE | `/roles/users` | `verein.role.manage` |
| GET | `/roles/users/{userId}` | `verein.role.manage` |
| GET | `/roles/{id}` | `verein.role.manage` (übergreifend) |
| PUT | `/roles/{id}` | Nextcloud-Administrator |
| DELETE | `/roles/{id}` | Nextcloud-Administrator |

## Berechtigungsliste

| Methode | Pfad | Erforderliches Recht |
|---|---|---|
| GET | `/permissions` | `verein.role.manage` (übergreifend) |

Rechte: `verein.member.view/manage`, `verein.finance.read/write/delete/export`, `verein.sepa.export`, `verein.role.manage`, `verein.club.manage`, `verein.audit.view`. Nextcloud-Administratoren haben alle Rechte in allen Vereinen. Details zur Rechtevergabe: [ARCHITEKTUR.md](ARCHITEKTUR.md#rechte).
