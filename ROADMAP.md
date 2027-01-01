# Planung

Stand: Version 1.34.0. Die Reihenfolge ist keine Zusage, sondern die aktuelle Absicht. Wünsche und Ideen gern als [Issue](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues).

## Fertig

| Thema | Inhalt |
|---|---|
| Mehrere Vereine | Vereine, Mitgliedschaften (eine Person in mehreren Vereinen), Bankkonten, Rechte je Verein |
| Mitglieder | Stammdaten, Deaktivieren, Import aus CSV mit Vorschau, IBAN-Prüfung und Dubletten-Erkennung, eigene Mitgliedsnummer je Verein, Liste nach jeder Spalte sortierbar, mehrere ausgewählte Mitglieder auf einmal ändern (eigenes Feld, Gruppe, Beitragskategorie) mit Vorschau, Fotos je Verein, Austrittsdatum einzeln per API und Schutz vor gleichzeitigen Änderungen, eigene Felder je Verein (Text, mehrzeiliger Text, Zahl, Datum, Auswahl, Mehrfachauswahl, Ja/Nein; Auswahlmöglichkeiten auf Wunsch als farbige Label) mit Filter in der Mitgliederliste, gruppiert in Bereiche mit eigenen Seh- und Änderungsrechten je Rolle |
| Mitgliedsbestätigung | E-Mail mit eigenem Text und Platzhaltern (auch eigene Felder, nur die für den Absender sichtbaren), nur auf Wunsch, Mitglieds-IBAN gekürzt |
| Bestandsmeldung | Jahrgänge nach Geschlecht zum Stichtag, XML-Datei der DOSB-Schnittstelle |
| Gruppen | Gruppen innerhalb des Vereins (z. B. Trainingsgruppen) mit Ein- und Austritt je Aufenthalt, Anzeige und Filter in der Mitgliederliste, auf Wunsch mit einer Nextcloud-Gruppe verbunden (Decks, Teamordner, Collectives) |
| Rechte | Rollen je Verein, auch nur für einzelne Gruppen (Abteilungsleitungen), automatische Rechte aus der Vereinsfunktion, Ämter je Verein als Bezeichnung, Selbstauskunft „Meine Daten“, auf Wunsch automatisch ein Nextcloud-Konto für neue Mitglieder |
| Beiträge | Kategorien (ein Betrag oder nach Alter gestaffelt mit einstellbarem Stichtag, jährlich bis monatlich zahlbar, einmalige Aufnahmegebühr, eigener Verwendungszweck), Beitragslauf mit Vorschau (wahlweise anteilig bei Eintritt im laufenden Jahr, oder Eintrittsjahr ganz beitragsfrei per Häkchen am Mitglied), Überfällige markieren, Mahnwesen (Zahlungserinnerung, 1. und letzte Mahnung, Schreiben per E-Mail über den Nextcloud-Mailserver oder als PDF), Mitglieder deaktivieren, zusätzlicher Beitrag je Gruppe (Abteilungsbeiträge), je Mitglied abweichend |
| SEPA | Lastschriftdatei (pain.008.001.02, auf Wunsch pain.008.001.08) je Verein und Konto, in der CI gegen das offizielle Schema geprüft, SEPA-Zeichensatz, Einzug nie vor Fälligkeit, Einzugsdatum nach Bankarbeitstagen oder frei wählbar, freiwillige Vorabankündigung per E-Mail, Mandatsverwaltung, Meldung nicht einziehbarer Beiträge mit Grund, Einzugsläufe mit Status „im Einzug“ (kein doppelter Einzug, danach bezahlt oder zurück auf offen), Buchungsübersicht je Einzug (CSV) |
| Online-Zahlung | Zahlungslinks von Mollie per E-Mail, eigener API-Schlüssel je Verein (auch Testschlüssel), bezahlte Beiträge werden automatisch verbucht, kein doppelter Einzug per SEPA. Mitglieder zahlen ihren Beitrag unter „Meine Daten“ selbst, verlängern vorzeitig und spenden (je Verein einschaltbar) |
| Kalender | Geburtstage und Jubiläen je Verein als App-Kalender über Nextclouds öffentliche Schnittstelle, sichtbar nur für ausgewählte Gruppen |
| Adressbuch | Aktive Mitglieder je Verein als schreibgeschütztes App-Adressbuch (Kontakte-App, Thunderbird, Handy über CardDAV) mit Funktion, Amt und Gruppen als Kategorien, Adresse, Geburtsdatum und freigegebene Fotos nur auf Wunsch, sichtbar nur für ausgewählte Gruppen |
| Sicherheit und Betrieb | Rechte- und CSRF-Prüfung pro Endpunkt (per Test erzwungen), Sicherheits-Audit 11/2026 umgesetzt (Rechte an vereinsübergreifenden Personendaten, Abteilungsleitungen ohne Beitragsfelder), tägliche Sicherung mit Wiederherstellung über `occ` oder die Oberfläche, Änderungsprotokoll mit Aufbewahrungsfristen, einheitliche Fehlerbehandlung |
| Datenschutz | Person anonymisieren statt löschen (mit Bestätigung durch Eintippen des Namens), Datenauskunft einer Person, Änderungsprotokoll ohne Klartext bei personenbezogenen Feldern, Reiter „Protokoll“ |
| Qualität | Automatische Tests und CI, Integrationstests gegen Nextcloud 33-35 mit SQLite, MySQL, MariaDB und PostgreSQL, API-Übersicht aus dem Code erzeugt |
| Übersetzungen | Englisch nach festem Glossar (per Test geprüft), Deutsch mitgeliefert (durchgehend „du“, auch in den Mahnschreiben), Niederländisch („je“) und Französisch („vous“); Oberfläche, Meldungen und Dokumente übersetzbar; Datum und Beträge nach Spracheinstellung; PDFs mit Unicode-Schrift; Briefe in der Sprache der Instanz, sonst in der des Erstellers |
| Installation | Release-Archiv ohne Kommandozeile installierbar (entpacken, hochladen, aktivieren), keine zusätzlichen PHP-Erweiterungen, Programme oder System-Cron nötig; in der CI aus dem Archiv in eine frische Nextcloud installiert und getestet |
| Oberfläche | Jede Seite in Englisch und Deutsch von Handy- bis Monitorbreite durchgeklickt; Listen einzeilig mit Aktionsmenü, Formulare auf Knopfdruck, Bestätigungen für Löschen in Rot |
| Unterstützung | Spenden über [GitHub Sponsors](https://github.com/sponsors/ghostsailorgit), verlinkt im App Store, im Repository und in der README |
| Lizenz | SPDX-Kopf in jeder Datei, REUSE-konform (per CI geprüft), Urheber des Ursprungsprojekts in `AUTHORS.md` |

## Als Nächstes

- PDF-Export langfristig direkt auf `tc-lib-pdf` umstellen: TCPDF 7 ist nur noch eine Übergangsschicht darüber und selbst als veraltet markiert.
- Wünsche aus den Issues.

## Ideen ohne Termin

- **Zusammenarbeit mit der App [Vereinsbuchhaltung](https://apps.nextcloud.com/apps/vereinsbuchhaltung)** eines anderen Entwicklers statt einer eigenen Finanzbuchhaltung: Schnittstellen, keine Zusammenlegung der Apps. Die Buchungsübersicht je Einzug ist der erste Schritt; Buchungen direkt zu übergeben bräuchte dort eine öffentliche Schnittstelle.

### Online-Zahlung über Mollie

**Nicht geplant:** wiederkehrender Einzug über Mollie (dafür gibt es den SEPA-Export), Rückerstattungen aus der App (Rückerstattung im Mollie-Konto, Beitrag von Hand wieder öffnen), weitere Zahlungsanbieter und Spendenbescheinigungen.

## Bekannte Einschränkungen

- Zahlungen über Mollie erscheinen erst nach einigen Minuten (Hintergrundjob, kein Webhook), beim selbst bezahlten Beitrag gleich nach der Rückkehr aus Mollie. Rückerstattungen und Rückbuchungen erkennt die App nicht.
- Die SEPA-Datei wird gegen das offizielle ISO-20022-Schema geprüft, aber noch nicht mit der Software einer Bank; vor dem ersten Einzug bitte mit dem Prüfwerkzeug der eigenen Bank kontrollieren.
- Die Vorabankündigung (Pre-Notification) ist freiwillig: per E-Mail aus dem Reiter „SEPA-Export“ oder auf eigenem Weg (Beitragsrechnung, Satzung, Papier). Wer keine E-Mail-Adresse hat, muss anders informiert werden; die App nennt diese Mitglieder.
- Alle Einzüge werden als Folgelastschrift (RCUR) gekennzeichnet; Erst- und Einmallastschriften gibt es nicht.
- Unterstützt werden Nextcloud 33 bis 35 und PHP 8.2 bis 8.5, in der CI mit echten Nextcloud-Installationen 33, 34 und 35 auf SQLite, MySQL 8.4, MariaDB 11.4 und 11.8 und PostgreSQL 17 mit PHP 8.2 bis 8.5 getestet (Installation, Migrationen, Kernfunktionen, HTTP-Rechteprüfung, Wiederherstellung einer Sicherung). Im echten Betrieb erprobt ist bisher nur Nextcloud 34 mit MySQL.
- Mitgeliefert sind Englisch, Deutsch, Niederländisch und Französisch; weitere Sprachen kommen, sobald die App im Nextcloud-Übersetzungsdienst (Transifex) ist.
- Der CSV-Import erkennt Spaltenüberschriften und Ja/Nein-Werte nur auf Englisch und Deutsch; niederländische und französische Meldungen nennen deshalb die englischen Wörter.
- Der CSV-Import erkennt Datumsangaben nur als TT.MM.JJJJ oder JJJJ-MM-TT (nicht im US-Format MM/DD/YYYY).
- Das Mitglieder-Adressbuch nutzt die Adressbuch-Schnittstelle von Nextclouds DAV-App (seit Nextcloud 19 stabil, auch von Nextclouds eigener App „Contacts Interaction“ genutzt), nicht die öffentliche `OCP`-API. Ändert ein großes Nextcloud-Update sie, fehlt im schlimmsten Fall nur das Adressbuch; die CI prüft es gegen Nextcloud 33 bis 35. Aus Kategorien entstehen in Thunderbird keine Verteilerlisten von selbst (das Add-on CardBook oder die Kontakte-App können an eine Kategorie schreiben).
