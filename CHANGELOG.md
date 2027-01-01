# Änderungen

Alle wichtigen Änderungen dieser App. Das Format folgt [Keep a Changelog](https://keepachangelog.com/de/), die Versionen folgen [Semantic Versioning](https://semver.org/lang/de/).

---

## [1.34.0] - 2027-01-01

### ✨ Neu
- **Gruppen mit Nextcloud verbinden:** Wer „Verein verwalten“ darf, verbindet im Reiter „Gruppen“ eine Gruppe des Vereins mit einer Nextcloud-Gruppe, zum Beispiel für Decks, Teamordner oder Collectives. Mitglieder der Gruppe mit verknüpftem Konto kommen automatisch hinein und beim Verlassen wieder heraus. Von Hand hinzugefügte Personen bleiben unberührt. Möglich sind eine neue Nextcloud-Gruppe oder eine, die man in Nextcloud selbst verwaltet; Nextcloud-Administratoren können jede außer `admin` verbinden.

---

## [1.33.0] - 2026-12-31

### ✨ Neu
- **Nextcloud-Konto für neue Mitglieder:** Legt ein Nextcloud-Administrator im Reiter „Verein“ eine Nextcloud-Gruppe fest, bekommt jedes neu angelegte Mitglied mit E-Mail-Adresse automatisch ein Konto in dieser Gruppe und eine E-Mail zum Setzen des Passworts. Der Kontoname ist `vorname.nachname` (ist er vergeben, kommt ein zufälliges Wort dazu), oder ganz zufällig, wenn Nextcloud Kontonamen selbst erzeugen soll. Ein vorhandenes Konto mit derselben Adresse wird verknüpft, wenn die anlegende Person „Rollen verwalten“ darf. Beim CSV-Import und beim Übernehmen aus einem anderen Verein entstehen keine Konten.

---

## [1.32.0] - 2026-12-31

### ✨ Neu
- **Mitgliedschaft selbst verlängern:** Hat der Verein einen Mollie-Zugang, bezahlen Mitglieder ihre offenen Beiträge unter „Meine Daten“ online. Ist nichts offen, legt „Mitgliedschaft verlängern“ den nächsten Beitrag an; bei einer vorzeitigen Verlängerung erscheint vorher eine Warnung. Der Beitragslauf berechnet ihn nicht noch einmal.
- **Spenden:** Schaltet der Verein es im Reiter „Verein“ ein, können Mitglieder unter „Meine Daten“ online spenden. Spenden stehen in einer eigenen Liste im Reiter „Finanzen“, nicht bei den Beiträgen.
- **Unbezahlte Spenden verwerfen:** Fehlt der Mollie-Schlüssel oder wurde er bei Mollie widerrufen, verwirft „Zahlungslinks verwerfen“ auch Spenden, deren Stand sich nicht mehr abfragen lässt, und nennt ihre Mollie-Nummern. Sonst ließen sich Schlüssel und Verein nicht mehr entfernen.
- **Selbst gestartete Zahlungen laufen nach einem Tag ab:** Ein Mitglied, das „Jetzt bezahlen“ anklickt und nicht fertig bezahlt, hält den Beitrag nicht dauerhaft aus dem SEPA-Einzug heraus. Ein Link, den der Vorstand per E-Mail schickt, läuft nicht ab. Eine Zahlung, die gerade läuft, geht beim Ablauf nicht verloren.

### 🔄 Geändert
- **„Meine Daten“ lädt schneller:** Die Berechnung der Verlängerung liest nur noch die Beiträge und die Mitgliedschaft der eigenen Person statt aller Beiträge des Vereins. Bei einem Verein mit über 40.000 Beiträgen sank die Ladezeit von etwa 2 Sekunden auf etwa 0,5 Sekunden.
- **Beitragstext beim Verlängern in der Sprache des Vereins:** Der Text („Mitgliedsbeitrag 2027“) steht in der Sprache, in der zuletzt der Beitragslauf des Vereins gemacht wurde, nicht in der Sprache des Mitglieds, das verlängert. Ist auf dem Server eine Sprache festgelegt (`default_language`), gilt diese wie bisher.

---

## [1.31.0] - 2026-12-30

### ✨ Neu
- **Beiträge online bezahlen (Mollie):** Im Reiter „Finanzen“ lassen sich für offene Beiträge Zahlungslinks per E-Mail verschicken. Bezahlte Beiträge werden nach einigen Minuten automatisch auf „bezahlt“ gesetzt. Beiträge mit aktivem Link kommen nicht in die SEPA-Datei, damit niemand doppelt zahlt; ein Link lässt sich jederzeit zurückziehen. Wird ein Beitrag storniert, geändert oder anders bezahlt, wird sein Link gesperrt. Geht trotzdem Geld ein, wird das gemeldet. Wurde eine begonnene Zahlung nicht abgeschlossen, steht das neben dem Link.
- **Eigener Mollie-Zugang je Verein:** Wer „Verein verwalten“ darf, hinterlegt im Reiter „Verein“ den API-Schlüssel des vereinseigenen Mollie-Kontos, auch einen Testschlüssel. Er wird vor dem Speichern bei Mollie geprüft, verschlüsselt abgelegt und nie wieder angezeigt; nach dem Wiederherstellen einer Sicherung muss er neu eingegeben werden.
- Mollie verarbeitet dabei Zahlungsdaten der Mitglieder (bitte in der Datenschutzerklärung des Vereins nennen) und berechnet Gebühren je Zahlung.
- Jeder Aufruf bei Mollie steht zur Fehlersuche im Nextcloud-Log, mit Mollies Begründung bei einer Ablehnung, aber ohne Schlüssel und Mitgliedsdaten.
- **Zahlungslinks verwerfen:** Lassen sich aktive Links nicht zurückziehen, etwa weil der Schlüssel nach einer Wiederherstellung fehlt oder ein anderes Mollie-Konto verwendet werden soll, gibt es im Reiter „Verein“ die Schaltfläche „Zahlungslinks verwerfen“. Bezahlte Links werden vorher verbucht, die übrigen soweit möglich bei Mollie archiviert; was dort noch bezahlbar bleibt, wird mit seiner Link-Nummer genannt. Danach lassen sich Schlüssel ersetzen oder entfernen und der Verein löschen, und die Beiträge kommen wieder in die SEPA-Datei.
- **Niederländisch und Französisch:** Oberfläche, Meldungen und Dokumente gibt es jetzt auch auf Niederländisch (`l10n/nl.json`, „je“) und Französisch (`l10n/fr.json`, „vous“), mit belgischen Fachbegriffen (Domiciliëring/domiciliation, Mededeling/communication). Welche Sprache erscheint, richtet sich wie bisher nach der Sprache des Kontos bzw. der Instanz. Der CSV-Import erkennt weiterhin nur englische und deutsche Überschriften.

### 🔄 Geändert
- **Offene Beiträge beim Entfernen nur mit Häkchen stornieren:** Hat ein Mitglied noch offene oder überfällige Beiträge, zeigt „Aus dem Verein entfernen“ das Häkchen „Offene Beiträge stornieren“; entfernt wird erst, wenn es gesetzt ist. Ohne offene Beiträge entfernt der Dialog wie bisher. Per API: `DELETE /members/{id}?cancelFees=1`, sonst antwortet der Server mit einem Fehler.
- Fehlermeldungen beim Speichern eines Mitglieds und im Dashboard erscheinen als Nextcloud-Hinweis und bleiben stehen, statt nach 5 Sekunden zu verschwinden; beim Mitglied stehen sie jetzt direkt über „Speichern“.
- Die Vorschau vor dem Zurückspielen einer Sicherung zählt die vorhandenen Daten, statt sie (samt Fotos) komplett zu laden.

### 🐛 Behoben
- **Altes Beitragsformular überschreibt keine Zahlung mehr:** Wurde ein Beitrag bezahlt oder per SEPA exportiert, während jemand sein Formular offen hatte, setzte das Speichern ihn wieder auf „unbezahlt“, und er konnte ein zweites Mal eingezogen werden. Jetzt erscheint ein Hinweis, und die Liste zeigt den aktuellen Stand.
- **Stornierte Beiträge zählen nicht mehr als ausstehend:** „Gesamt ausstehend“ im Reiter „Finanzen“ enthielt auch stornierte Beiträge.
- **Mitglieder anlegen, entfernen und anonymisieren ganz oder gar nicht:** Ein Fehler mittendrin (z. B. eine nicht mehr vorhandene zahlende Person) konnte Personen ohne Mitgliedschaft oder halb entfernte Daten zurücklassen. Jetzt wird dann alles zurückgenommen.
- **Verein löschen ganz oder gar nicht:** Ein Datenbankfehler mittendrin konnte einen Verein ohne Beiträge und Einstellungen zurücklassen.
- **Übernommene Personen stehen im Protokoll:** Wurde eine Person aus einem anderen Verein hinzugefügt, fehlte der Eintrag, wer das getan hat.
- **„Bezahlt am“ auch bei Zahlungen von Hand:** Wird ein Beitrag im Formular auf „bezahlt“ gestellt, steht jetzt das Datum dabei; wird er wieder geöffnet, verschwindet es.
- **Große Sicherungen hochladen:** Eine Sicherung mit einigen hundert Mitgliederfotos war größer als die erlaubten 20 MB und ließ sich nicht wieder hochladen. Jetzt sind 100 MB möglich; bei noch größeren Dateien nennt die Meldung den `occ`-Befehl.
- **Beiträge im Einzug fehlen nicht mehr in der Statistik:** Nach einem SEPA-Export standen sie weder unter offen noch bezahlt oder überfällig. Jetzt gibt es dafür eine eigene Kachel und einen eigenen Balken.
- **Keine doppelten Mahnungen bei gleichzeitigen Mahnläufen:** Starteten zwei Personen den Mahnlauf im selben Moment, bekam jedes Mitglied zwei Schreiben.
- **Gruppen zählen überall gleich:** Wer eine Gruppe zu einem späteren Tag verlässt, fehlte sofort in der Gruppenliste, war für die Abteilungsleitung aber noch sichtbar. Jetzt zählt der letzte Tag überall mit.
- **Geburtstage und Jubiläen im Dashboard kurz nach Mitternacht:** Die Liste begann in den ersten ein bis zwei Stunden des Tages noch mit dem Vortag.
- **„Bezahlt am“ zeigt den richtigen Tag:** Zahlungen kurz nach Mitternacht standen mit dem Vortag in der Liste (gespeichert wurde die UTC-Zeit).
- **Alter und Mitgliedsjahre kurz nach Mitternacht:** Am Geburtstag stand in den ersten ein bis zwei Stunden noch das alte Alter in der Mitgliederliste.
- **Ein Zahlungslink hält die anderen nicht mehr auf:** Gab Mollie zu einem Link dauerhaft keine brauchbare Antwort, prüfte der Hintergrundjob immer wieder nur diesen, und Zahlungen aller Vereine blieben unverbucht.
- **Online-Zahlungen stehen mit dem richtigen Tag in der Liste:** Zahlungen kurz nach Mitternacht erschienen mit dem Vortag (gespeichert wurde die UTC-Zeit).

### 🔒 Sicherheit
- **Mitglied mit verknüpftem Konto entfernen nur mit „Rollen verwalten“:** Wer nur Mitglieder verwalten darf, konnte ein Mitglied mit verknüpftem Nextcloud-Konto aus dem Verein entfernen und ihm so die Rechte aus seiner Mitgliedschaft nehmen, obwohl Austrittsdatum und Deaktivieren dafür schon „Rollen verwalten“ verlangen. Entfernen verlangt jetzt dasselbe Recht.
- **Gelöschte Konten hinterlassen keine Rechte:** Wird ein Nextcloud-Konto gelöscht, entfernt die App seine Rollen und die Verknüpfung mit dem Mitglied. Bisher bekam ein neues Konto mit demselben Benutzernamen die Rechte und „Meine Daten“ der früheren Person. Das Mitglied selbst bleibt erhalten.

---

## [1.30.0] - 2026-12-30

### ✨ Neu
- **SEPA-Datei auch als pain.008.001.08 (#90):** Im SEPA-Tab lässt sich neben dem bisherigen Format pain.008.001.02 (bleibt Standard) pain.008.001.08 wählen: anderer Namespace und `BICFI` statt `BIC`, sonst gleicher Aufbau, ohne Anschrift (bei Inlands- und SEPA-Lastschriften nicht nötig). Die Datei wird in der CI gegen das offizielle Schema geprüft. Die Deutsche Kreditwirtschaft hat die Abkündigung der Altformate vom November 2026 ausgesetzt; welches Format die eigene Bank annimmt, bitte dort erfragen.
- **Einzug an die Vereinsbuchhaltung übergeben (#91):** Ist die App Vereinsbuchhaltung (ab 0.60.0) installiert, bietet jeder Einzug in der Liste „Einzüge“ den Knopf „An die Vereinsbuchhaltung übergeben“. Er schickt je Einzugsdatum, Beitragsart und Kategorie einen Buchungsvorschlag (ohne Namen) über deren OCS-Schnittstelle, mit dem eigenen Konto; die Buchhaltung teilt die eine Gutschrift auf dem Kontoauszug damit mit einem Klick auf. Das Konto je Kategorie wählst du beim Übergeben (es wird im Browser gemerkt). Gebucht wird nichts automatisch. Dafür merkt sich jeder neue Einzug, woraus er besteht (neue Spalte `bookings`); ältere Einzüge lassen sich nicht übergeben.

### 🐛 Behoben
- **CSV-Export enthält Mandatsreferenz und Unterschriftsdatum (#92):** Die Spalten „Mandatsreferenz“ und „Unterschriftsdatum“ fehlten (das Papiermandat war schon dabei). Der Import liest sie wieder ein, auch unter der Überschrift „Unterschriftsdatum“.

---

## [1.29.3] - 2026-12-25

### 🔒 Sicherheit
- **Bankdaten nur noch mit Recht sichtbar (#101):** Wer Mitglieder nur ansehen darf (`verein.member.view`), sieht IBAN, BIC und Lastschriftmandat weder in der Mitgliederliste und Detailansicht noch im CSV-Export und im Datenexport einer Person; die Felder bleiben leer. Sehen dürfen sie, wer die Mitglieder des ganzen Vereins verwalten darf (`verein.member.manage`) oder das Recht `verein.member.bank` hat (für Abteilungsleitungen nur bei Mitgliedern ihrer Gruppen). **Achtung:** Rollen, die bisher nur „Mitglieder ansehen“ hatten, sehen nach dem Update keine Bankdaten mehr; wer sie braucht, bekommt in der Rolle „Bankdaten und Mandat“ dazu.

### 🐛 Behoben
- **Escape schließt die Dialoge „Person unwiderruflich anonymisieren“ und „Ausgewählte ändern“:** Stand der Cursor in einem Eingabefeld, reagierten beide nicht auf die Taste. Eine offene Auswahlliste schließt sich beim ersten Escape, der Dialog beim zweiten.

### 🔄 Geändert
- **Offene Beiträge beim Entfernen nur mit Häkchen stornieren:** Hat ein Mitglied noch offene oder überfällige Beiträge, zeigt „Aus dem Verein entfernen“ das Häkchen „Offene Beiträge stornieren“; entfernt wird erst, wenn es gesetzt ist. Ohne offene Beiträge entfernt der Dialog wie bisher. Per API: `DELETE /members/{id}?cancelFees=1`, sonst antwortet der Server mit einem Fehler.

---

## [1.29.2] - 2026-12-23

### 🔒 Sicherheit
- **axios aktualisiert:** Das Frontend enthält jetzt eine axios-Version ohne die Lücke [GHSA-6746-99mh-37fc](https://github.com/advisories/GHSA-6746-99mh-37fc) (unbemerkt veränderte Prototypen konnten beim Abbrechen einer Anfrage einen Fehler auslösen). Am Verhalten der App ändert sich nichts.

---

## [1.29.1] - 2026-12-20

### 🔧 Geändert
- **PDF-Export mit TCPDF 7:** Der Sicherheitshinweis zu TCPDF 6 ([GHSA-w76r-cf73-c2vx](https://github.com/tecnickcom/TCPDF/security/advisories/GHSA-w76r-cf73-c2vx)) betraf die App nicht, musste aber ausgenommen werden; die Ausnahme ist wieder entfernt. Mitglieder- und Beitragsliste, Mahnschreiben und Mitgliedsbestätigung sehen aus wie bisher. In den beiden Listen entfallen nur die leeren Linien am oberen und unteren Seitenrand, und „Seite 2 von 2“ steht jetzt wirklich rechtsbündig.
- Die Schrift DejaVu Sans liegt jetzt in der App selbst (`fonts/`), weil TCPDF 7 keine Schriften mehr mitliefert.

---

## [1.29.0] - 2026-12-20

### ✨ Neu
- **Farbige Status-Label** ([#83](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/83)): Bei eigenen Feldern der Art „Auswahl“ und „Mehrfachauswahl“ lässt sich jeder Möglichkeit eine Farbe geben, z. B. für einen Bearbeitungsstatus wie „Adresse prüfen“ oder „Begrüßungsschreiben fehlt“. Solche Felder stehen in der Mitgliederliste als farbige Label ganz vorne, gleich nach der Mitgliedsnummer. Filtern lässt sich danach wie bisher über „Eigenes Feld“, und der Bereich des Feldes regelt, wer die Label sieht und ändert.
- **Sammeländerung bei Mehrfachauswahl:** „Eigenes Feld setzen“ kann Werte jetzt hinzufügen oder entfernen, ohne die anderen Werte der Mitglieder anzutasten. Bisher wurden immer alle Werte ersetzt; das geht weiterhin über „Alle Werte ersetzen“. Voreingestellt ist Hinzufügen. Per API: `mode` = `add`, `remove` oder `set` (Standard) bei `POST /members/bulk`.

---

## [1.28.0] - 2026-12-20

### ✨ Neu
- **Mehrzeiliger Text als eigenes Feld** ([#82](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/82)): Unter „Eigene Felder“ gibt es die neue Feldart „Mehrzeiliger Text“, z. B. für Bemerkungen zu einem Mitglied (bis 5000 Zeichen, Zeilenumbrüche bleiben erhalten). Wie bei jedem eigenen Feld bestimmt der Bereich, welche Rollen es sehen und ändern dürfen. In der Mitgliederliste steht der Anfang des Textes, der ganze erscheint beim Darüberfahren. Filter („enthält …“), Sammeländerung, CSV-Export und -Import und der Platzhalter in der Mitgliedsbestätigung funktionieren wie bei den anderen Feldern.
- **Wichtig bei internen Bemerkungen:** Ein Mitglied mit verknüpftem Konto sieht eigene Felder unter „Meine Daten“. Für Notizen, die nur der Vorstand sehen soll, einen Bereich anlegen und dort die Sichtbarkeit für das Mitglied ausschalten. In der Datenauskunft, die der Verein für ein Mitglied erstellt, stehen sie trotzdem.

---

## [1.27.2] - 2026-12-14

### 🐛 Behoben
- **Offene Beiträge im Dashboard immer 0** ([#79](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/79)): Das Dashboard zählte nur Beiträge mit dem Status „pending“, angelegt werden sie aber als „open“. Offene und fällige Beiträge werden jetzt gezählt; ob ein Beitrag fällig ist, richtet sich nach dem heutigen Tag in deiner Zeitzone. Stornierte Beiträge zählen nicht mehr zur Gesamtsumme.
- **Sicherheitshinweis zu TCPDF** ([GHSA-w76r-cf73-c2vx](https://github.com/tecnickcom/TCPDF/security/advisories/GHSA-w76r-cf73-c2vx)): TCPDF 6 folgt Weiterleitungen, wenn es selbst Inhalte aus dem Netz lädt. Die App nutzt diesen Weg nicht (sie gibt TCPDF keine Adressen und kein HTML; das Vereinslogo lädt sie selbst über Nextcloud und übergibt nur die Bilddaten) und ist nicht betroffen. Der Hinweis ist in `composer.json` mit dieser Begründung ausgenommen, damit Tests und Release-Archiv wieder gebaut werden; der Umstieg auf TCPDF 7 ist geplant.

### ✨ Neu
- **Unterstützen:** Wer die Weiterentwicklung unterstützen möchte, findet einen Spenden-Link zu GitHub Sponsors im App Store, im Repository („Sponsor“) und in der README. In der App selbst ändert sich nichts.

---

## [1.27.1] - 2026-12-10

### 🐛 Behoben
- **Menü „Ausgewählte ändern“ unsichtbar** ([#75](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/75)): Gab es nur eine mögliche Aktion (etwa in einem Verein ohne Gruppen und eigene Felder nur „Beitragskategorie setzen“), wurde sie als leere Schaltfläche ohne Symbol angezeigt und war nicht zu sehen. Das Menü erscheint jetzt immer mit seiner Beschriftung.

---

## [1.27.0] - 2026-12-10

### ✨ Neu
- **Mehrere Mitglieder auf einmal ändern** ([#75](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/75)): In der Mitgliederliste blendet „Mitglieder auswählen“ eine Spalte mit Kästchen ein. „Alle angezeigten auswählen“ nimmt alle Mitglieder, die die Filter gerade zeigen, „Auswahl aufheben“ leert die Auswahl. Unter „Ausgewählte ändern“ lässt sich für alle Ausgewählten ein eigenes Feld setzen oder leeren (auf Wunsch nur dort, wo es noch leer ist), die Ausgewählten einer Gruppe hinzufügen (mit Eintrittsdatum) oder ihre Beitragskategorie setzen. Welche Mitglieder ausgewählt werden, bestimmen die vorhandenen Filter, z. B. „eigenes Feld ist leer“ oder „ist gleich Wert“.
- Vor jeder Änderung zeigt eine Vorschau, wie viele Mitglieder sich ändern, wie viele schon passen und welche mit welchem Grund nicht geändert werden können (z. B. ausgetreten). Erst „… Mitglieder ändern“ schreibt, alles oder nichts in einem Schritt, jede Änderung steht wie gewohnt im Protokoll. Es gelten dieselben Rechte wie beim einzelnen Bearbeiten: Abteilungsleitungen nur für Mitglieder und Gruppen ihrer Gruppen und ohne Beitragskategorie, eigene Felder nur, wenn man sie ändern darf. Per API: `POST /members/bulk`.

---

## [1.26.1] - 2026-12-10

### 🐛 Behoben
- **Installation auf MariaDB** ([#74](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/74)): Auf MariaDB ließ sich die App nicht aktivieren, wenn Nextcloud die Datenbank-Migrationen einzeln ausführte (etwa weil schon Tabellen einer früheren Installation vorhanden waren): Eine Migration scheiterte an der Spalte `period`, `PERIOD` ist in MariaDB ein Schlüsselwort. Die Spalte wird jetzt überall korrekt maskiert angelegt. Bestehende Installationen sind nicht betroffen und ändern sich nicht; wer beim Aktivieren an dem Fehler hängengeblieben ist, kann die App nach dem Update einfach erneut aktivieren.
- Die CI testet zusätzlich Nextcloud 35 mit MariaDB 11.8 und spielt auf jeder Datenbank alle Migrationen einzeln durch, wie bei einem Update. Bisher prüfte sie nur Neuinstallationen, bei denen Nextcloud alle Tabellen in einem Schritt anlegt; dort fiel der Fehler nicht auf.

---

## [1.26.0] - 2026-12-09

### ✨ Neu
- **Mitgliedsfotos** ([#69](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/69)): Im Mitgliederformular lässt sich ein Foto hochladen, ersetzen und entfernen (JPEG oder PNG bis 5 MB). Gespeichert wird es verkleinert auf höchstens 512 Pixel und neu kodiert, also ohne Standort- und Kameradaten; das Original wird nicht aufbewahrt. Jeder Verein pflegt sein eigenes Foto eines Mitglieds, ein Foto erscheint nie in einem anderen Verein. Die Mitgliederliste zeigt ein kleines Vorschaubild. Ändern darf das Foto, wer das Mitglied bearbeiten darf (Abteilungsleitungen nur in ihren Gruppen), sehen, wer das Mitglied sehen darf.
- **Fotos im Mitglieder-Adressbuch**: nur wenn der Verein in seinen Einstellungen „Fotos“ fürs Adressbuch einschaltet **und** das Foto im Mitgliederformular mit „Foto im Adressbuch zeigen“ freigegeben ist; beides ist zunächst aus. Das Foto steckt in der Kontaktkarte selbst (keine öffentliche Bild-Adresse). Hochladen, Ersetzen, Entfernen und Zurücknehmen der Freigabe ändern die Karte beim nächsten Abgleich. Bereits auf Geräte synchronisierte Kopien kann der Server nicht zurückholen.
- Fotos gehören zur Sicherung und Wiederherstellung (ältere Sicherungen ohne Fotos lassen vorhandene Fotos unverändert), werden beim Anonymisieren in allen Vereinen und beim Entfernen aus dem Verein gelöscht und im Protokoll vermerkt (ohne Bild).

---

## [1.25.0] - 2026-12-09

### ✨ Neu
- **Mitgliederliste sortieren** ([#70](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/70)): Ein Klick auf eine Spaltenüberschrift (Nr., Name, E-Mail, Telefon, Ort, Konto, Alter, Mitglied seit, Funktion) sortiert danach, ein zweiter Klick dreht die Richtung um. Der Browser merkt sich die Wahl. Ohne Wahl ist die Liste nach Nachname und Vorname sortiert statt in der Reihenfolge der Erfassung; Mitglieder ohne Wert stehen immer am Ende. Der Name steht jetzt als „Mustermann, Max“ ohne Anrede in der Liste.
- **Nur das Austrittsdatum per API setzen** ([#68](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/68)): `PUT /members/{id}/leave-date` mit `leaveDate` ändert allein das Austrittsdatum, z. B. für ein Werkzeug, das Kündigungen verarbeitet. Alle anderen Daten bleiben, niemand wird gelöscht oder deaktiviert; es gelten dieselben Rechte wie im Formular, die Änderung steht im Protokoll.
- **Schutz vor gleichzeitigen Änderungen** ([#68](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/68)): Jedes Mitglied hat eine Revision (`ETag` bzw. Feld `revision`). Wer sie beim Ändern als `If-Match` mitschickt, bekommt 412 statt eine Änderung von jemand anderem zu überschreiben. Das Mitgliederformular nutzt das selbst: Hat jemand das Mitglied geändert, während das Formular offen war, wird nicht mehr still überschrieben, sondern um Neuladen gebeten.

### 🔒 Sicherheit
- **JavaScript-Abhängigkeiten:** `dompurify` (indirekt über die Nextcloud-Bibliotheken) auf 3.5.1 angehoben, ohne die bekannte Schwachstelle beim Bereinigen von Vorlagen-Ausdrücken.

---

## [1.24.0] - 2026-12-02

### ✨ Neu
- **Mitglieder-Adressbuch je Verein** ([#28](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/28)): Im Reiter „Verein“ lassen sich Nextcloud-Gruppen eintragen, deren Mitglieder das Adressbuch „Mitglieder &lt;Verein&gt;“ sehen – in der Kontakte-App, in Thunderbird und auf dem Handy über CardDAV. Es enthält die aktiven Mitglieder mit Name, E-Mail und Telefon, auf Wunsch auch Adresse und Geburtsdatum. Funktion (Vorstand, Kassierer), Amt und die Gruppen im Verein erscheinen als Kategorien, so lässt sich z. B. an alle Trainer oder eine Trainingsgruppe schreiben. Wie beim Vereinskalender wird nichts gespeichert oder synchronisiert: Die Karten entstehen bei jedem Abruf aus den Mitgliederdaten und sind immer aktuell; Ehemalige, Verstorbene, Deaktivierte und Anonymisierte erscheinen nicht. Das Adressbuch ist schreibgeschützt (gepflegt wird nur in der Vereinsverwaltung). Ohne eingetragene Gruppe sieht es niemand.

### 🔒 Sicherheit
- **JavaScript-Abhängigkeiten:** `minimatch` und `terser` (indirekt über die Build-Werkzeuge) auf Versionen ohne bekannte Schwachstellen angehoben.

---

## [1.23.2] - 2026-11-17

### 🐛 Behoben
- **Mahnwesen:** Verstorbene bekommen keine Zahlungserinnerung und keine Mahnung mehr. Ihre offenen Beiträge erscheinen in der Vorschau mit dem Grund „verstorben“ und landen auch nicht im Schreiben an den Zahler (z. B. die Eltern). Gefunden beim Pentest des Sicherheits-Audits.

---

## [1.23.1] - 2026-11-17

### 🔒 Sicherheit
- **Sicherungen wiederherstellen** dürfen außer Nextcloud-Administratoren nur noch Personen, die zusätzlich Rollen verwalten dürfen (und weiter nur bei genau einem Verein). Eine Sicherung enthält Konto-Verknüpfungen, Funktionen und die Zuordnung Funktion → Rolle; eine präparierte Datei konnte darüber Rechte vergeben, obwohl Rollen und Rollenzuweisungen seit 1.23.0 unverändert bleiben. Gefunden beim Pentest des Sicherheits-Audits.

---

## [1.23.0] - 2026-11-17

Umsetzung eines Sicherheits-Audits des Codes.

### 🔒 Sicherheit
- **Personen in mehreren Vereinen:** Eine Person ist ein Datensatz für alle ihre Vereine. Deshalb verknüpft ein Nextcloud-Konto nur noch, wer in **allen** Vereinen der Person Rollen verwalten darf (das Konto bekommt in jedem davon Rechte). IBAN/BIC, E-Mail-Adresse und „verstorben“ ändert nur, wer die Person in allen ihren Vereinen verwalten darf. Im Formular sind solche Felder dann gesperrt, mit Hinweis.
- **Austritt und Rechte:** Austrittsdatum, „Datum unbekannt“ und „verstorben“ beenden automatische Rechte. Ist ein Konto verknüpft, ändert sie daher nur, wer Rollen verwalten darf.
- **Abteilungsleitungen:** Beitragskategorie, Ehrenmitglied, beitragsfrei im Eintrittsjahr und Zahler ändern sie nicht mehr. Für Bankdaten und Mandat brauchen sie das neue Recht „Bankdaten und Mandat (bei Mitgliedern nur einiger Gruppen)“; wer Mitglieder des ganzen Vereins verwaltet, braucht es nicht. Eine beendete Gruppenzugehörigkeit öffnen oder verlängern sie nicht wieder. „Person aus anderem Verein hinzufügen“ zeigt aus Vereinen, in denen man nur einige Gruppen verwaltet, nur Personen dieser Gruppen.
- **Wiederherstellen einer Sicherung** durch jemanden, der kein Nextcloud-Administrator ist, lässt Rollen, Rollenzuweisungen und das Änderungsprotokoll unverändert. Die Vorschau sagt das.
- Die Kontosuche im Reiter „Rollen“ hält sich an die Teilen-Einstellungen von Nextcloud (z. B. nur Konten der eigenen Gruppen). Die Kontosuche im Mitgliederformular nennt den Namen der verknüpften Person nur, wenn sie im eigenen Verein ist.
- Mahnungen und Mitgliedsbestätigungen per E-Mail sind je Konto auf 20 bzw. 60 Aufrufe pro Stunde begrenzt.
- CSV-Export: Felder mit einem Wagenrücklauf werden wie Zeilenumbrüche in Anführungszeichen gesetzt.
- TCPDF mindestens 6.10.

### ✨ Neu
- **Einzugsläufe im SEPA-Export:** Die Beiträge einer erstellten Datei stehen auf „im Einzug“ und kommen in keine spätere Datei, auch nicht bei einem zweiten Klick oder durch eine zweite Person. Der Reiter listet die Läufe; ist das Geld da, markiert man sie als bezahlt, wurde die Datei nicht eingereicht oder abgelehnt, setzt man sie wieder auf unbezahlt.
- **Eigene Felder:** Bereiche haben den Schalter „Für das Mitglied unter ‚Meine Daten‘ sichtbar“ (Standard: ja), z. B. für vereinsinterne Notizen.

### 🐛 Behoben
- Ein Austrittsdatum in der Zukunft wirkt erst ab dem Tag danach: Bis dahin bleibt die Person Mitglied, mit ihren Rechten, in Listen und Statistik. Der Beitragslauf berechnet einen Zeitraum nicht mehr, der erst nach dem Austritt beginnt.
- Zwei gleichzeitige Beitragsläufe können nicht mehr dieselben Beiträge doppelt anlegen.
- Kein SEPA-Einzug vom Konto einer verstorbenen Person (das Mandat endet mit dem Tod).

---

## [1.22.0] - 2026-11-17

### ✨ Neu
- **Eigene Felder vervollständigt** ([#49](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/49)):
  - **Mehrfachauswahl:** Neue Feldart, bei der man mehrere Möglichkeiten zugleich wählt, z. B. Instrumente oder Lizenzen. In Liste, „Meine Daten“ und Mitgliedsbestätigung durch Kommas getrennt, im CSV-Export durch „;“. Der Import liest „;“, Zeilenumbrüche und Kommas (eine Möglichkeit, die selbst ein Komma enthält, wird erkannt). Wechselt ein Feld von Auswahlliste auf Mehrfachauswahl, bleiben die Werte erhalten.
  - **Filter in der Mitgliederliste:** Unter der Gruppe wählt man ein eigenes Feld und eine Bedingung: ausgefüllt, nicht ausgefüllt, eine bestimmte Möglichkeit (Auswahl und Mehrfachauswahl), Ja/Nein oder „enthält …“ mit einem Text (bei Datumsfeldern z. B. „2026“). Gefiltert wird nur, was man sehen darf.
  - **Platzhalter in der Mitgliedsbestätigung:** `{feld:Name}` (oder `{field:Name}`) setzt den Wert eines eigenen Feldes ein, Groß- und Kleinschreibung egal, Datum im Briefformat. Ausgefüllt werden nur Felder, die der Absender sehen darf; ein Feld aus einem für ihn gesperrten Bereich bleibt leer.

### 🔧 Intern
- Auf GitHub wird immer die höchste stabile Version als „Latest“ markiert, nicht die zuletzt fertig gebaute (1.20.0 war nach 1.21.0 fertig und galt deshalb als neueste).

---

## [1.21.0] - 2026-11-16

### ✨ Neu
- **Ämter:** Unter „Verein“ trägt man die Ämter des Vereins ein, z. B. 1. Vorsitzender, Schriftführerin, Jugendwart. Im Mitgliederformular wählt man das Amt eines Mitglieds; es steht in der Mitgliederliste neben der Funktion, lässt sich suchen, ist Teil von CSV-Export und -Import (Spalte „Amt“), „Meine Daten“ und dem Platzhalter `{amt}`. Das Amt ist nur eine Bezeichnung: Die Rechte kommen weiter aus der Funktion Mitglied, Kassierer oder Vorstand.
- **Mitgliedsbestätigung als PDF:** Derselbe Text wie in der E-Mail als Brief mit Absender, Anschrift, Datum und Vereinslogo. Er lässt sich über die Aktionen des Mitglieds herunterladen und hängt der E-Mail an. Das Logo wird über Nextclouds eigenen Zugang geholt (nur PNG oder JPEG bis 1 MB, keine internen Adressen); klappt das nicht, entsteht der Brief ohne Logo.

### ⚡ Schneller
- Die Reiter werden erst beim ersten Öffnen geladen. Der Startcode ist dadurch nur noch etwa halb so groß (646 statt 1.261 KB, komprimiert 177 statt 305 KB).

---

## [1.20.0] - 2026-11-16

### ✨ Neu
- **Abteilungsleitungen** ([#25](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/25)): Eine Rolle lässt sich unter „Rollen“ nur für bestimmte Gruppen zuweisen, z. B. „Abteilungsleitung“ nur für „Fußball“. Wer so eine Rolle hat, sieht und bearbeitet nur die Mitglieder, die gerade in einer dieser Gruppen sind: in der Mitgliederliste, bei den Gruppen, in Statistik, Export, Datenauskunft und Bestandsmeldung. Neue Mitglieder legt er in einer seiner Gruppen an. Gruppen anlegen, CSV-Import und Personen aus anderen Vereinen übernehmen bleiben dem ganzen Verein vorbehalten. Eine auf Gruppen beschränkte Rolle gibt nur die Rechte für Mitglieder weiter; Finanzen, SEPA, Rollen und Vereinseinstellungen gelten immer für den ganzen Verein. Der Vorstand und alle Rollen ohne Gruppen sehen weiter alles.

---

## [1.19.0] - 2026-11-16

### ✨ Neu
- **Bereiche für eigene Felder mit eigenen Rechten** ([#49](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/49)): Unter „Verein“ → „Eigene Felder“ lassen sich Bereiche anlegen, z. B. „Bankdaten“, „Verein intern“ oder „Führungszeugnis“. Je Bereich wählt man die Rollen, die ihn sehen, und die, die ihn ändern dürfen. Felder eines Bereichs bekommen nur diese Rollen zu sehen, auch in der Mitgliederliste, im CSV-Export und im Datenexport eines Mitglieds; der Import füllt sie nur für Berechtigte. Wer den Verein verwalten darf, sieht immer alles. Felder ohne Bereich verhalten sich wie bisher. Im Mitgliederformular erscheinen die Felder nach Bereichen gruppiert, nicht änderbare Felder schreibgeschützt. Ein Bereich lässt sich nur löschen, wenn keine Felder mehr darin sind. Unter „Meine Daten“ sieht jedes Mitglied weiterhin alle eigenen Werte.

---

## [1.18.1] - 2026-11-16

### 🐛 Behoben
- **Auswahlfelder im Mitgliederformular** ([#47](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/47)): Der sichtbare Rahmen von Anrede, Geschlecht, Kategorie, „Beitrag zahlt“ und Konto war 4 px niedriger als der der Textfelder daneben (in Firefox und Chromium). Jetzt sind alle Felder gleich hoch und bündig.

---

## [1.18.0] - 2026-11-16

### ✨ Neu
- **Ausgetreten, Datum unbekannt:** Für Mitglieder, bei denen nur bekannt ist, dass sie ausgetreten sind (etwa aus alten Listen), gibt es neben dem Austrittsdatum einen Haken. Sie zählen überall als ehemalige Mitglieder: kein Beitrag, kein Eintrag im Vereinskalender, keine automatischen Rechte, nicht in der Bestandsmeldung. Im CSV-Import wird in der Spalte „Austritt“ auch „unbekannt“ (oder „ausgetreten“, „?“) verstanden, der Export schreibt „unbekannt“.

---

## [1.17.0] - 2026-11-15

### ✨ Neu
- **Eigene Felder** ([#49](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/49)): Jeder Verein legt im Reiter „Verein“ selbst fest, welche Angaben er zusätzlich braucht, etwa Lizenz, Passnummer, Instrument oder Graduierung. Arten: Text, Zahl, Datum, Auswahlliste und Ja/Nein, wahlweise als Pflichtfeld und als Spalte in der Mitgliederliste. Die Felder erscheinen im Mitgliederformular, sind durchsuchbar, stehen in CSV-Export und -Import (Spaltenüberschrift = Name des Feldes) und unter „Meine Daten“. Sie sind Teil der Sicherung, werden beim Austritt aus dem Verein und beim Anonymisieren gelöscht, und das Änderungsprotokoll nennt nur, welches Feld sich geändert hat.

---

## [1.16.0] - 2026-11-15

### ✨ Neu
- **Eigener Beitrag in einer Gruppe** ([#25](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/25)): Bei jedem Mitglied einer Gruppe lässt sich statt der Kategorie der Gruppe eine eigene wählen, etwa für passive Mitglieder oder beitragsfrei für Ehepartner. Das geht auch in Gruppen ohne eigenen Beitrag. Zuordnen darf, wer Beitragskategorien ändern darf; eine so genutzte Kategorie lässt sich nicht löschen und nicht zur Standardkategorie machen.

---

## [1.15.0] - 2026-11-15

### ✨ Neu
- **Recht „Sichern und wiederherstellen“** ([#50](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/50)): Auch ohne Nextcloud-Administratorrechte lassen sich Sicherungen anlegen, herunterladen und zurückspielen, wenn die Rolle dieses Recht hat. Weil eine Sicherung alle Vereine der Installation umfasst, gilt das Recht nur, solange es genau einen Verein gibt; danach bleibt es Nextcloud-Administratoren vorbehalten.

---

## [1.14.0] - 2026-11-15

### ✨ Neu
- **Eigene Mitgliedsnummer** ([#49](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/49)): Je Mitgliedschaft lässt sich eine Mitgliedsnummer vergeben (bis 20 Zeichen, je Verein eindeutig). Sie erscheint in der Mitgliederliste statt der internen Nummer, ist durchsuchbar, steht in CSV-Export und -Import, unter „Meine Daten“ und im Platzhalter `{mitgliedsnummer}` der Mitgliedsbestätigung. Ohne eigene Nummer bleibt es bei der internen.

---

## [1.13.0] - 2026-11-15

### ✨ Neu
- **Wiederherstellen über die Oberfläche** ([#50](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/50)): Im Reiter „Verein“ können Nextcloud-Administratoren eine Sicherung zurückspielen, aus der Liste oder aus einer heruntergeladenen Datei. Vorher zeigt die App, was sich ändert, und sichert den aktuellen Stand; die Wiederherstellung wird im Nextcloud-Protokoll vermerkt. Damit geht es auch ohne `occ`, etwa bei einer verwalteten Nextcloud. Sicherungen aus einer neueren App-Version werden abgelehnt.

### 🐛 Behoben
- Datei-Uploads über die interne API verloren ihre Datei, sobald die Vereins-ID ergänzt wurde (betraf bisher keine Funktion).

---

## [1.12.1] - 2026-11-15

### 🐛 Behoben
- **Einheitliche Felder** ([#47](https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung/issues/47)): Im Mitgliederformular sind alle Felder gleich hoch und stehen auf einer Linie, auch die Auswahl des Nextcloud-Kontos und der Gruppen. Datums-, Zahlen- und Monatsfelder sehen in der ganzen App aus wie die übrigen Nextcloud-Felder.
- **Abhängigkeiten:** `fast-xml-parser` und `serialize-javascript` aktualisiert (Hinweise von Dependabot mit niedriger Stufe).
- **Beschreibung im App Store** um die Funktionen seit 1.4.0 ergänzt.

---

## [1.12.0] - 2026-11-09

### ✨ Neu
- **Beiträge für Abteilungen:** Einer Gruppe lässt sich eine Beitragskategorie zuordnen. Wer am Ende des Abrechnungszeitraums in der Gruppe ist, zahlt sie zusätzlich zum eigenen Beitrag, mit Altersstaffel und eigenem Zahlungsintervall der Kategorie. Der Beitragslauf legt dafür je Gruppe einen eigenen Beitrag an, der SEPA-Export fasst alles je Zahler zu einer Lastschrift zusammen, und die Buchungsübersicht zeigt die Summen je Gruppe. Die Aufnahmegebühr bleibt beim Verein. Zuordnen darf, wer auch Beitragskategorien ändern darf.

---

## [1.11.0] - 2026-11-09

### ✨ Neu
- **Buchungsübersicht je Einzug:** Die Vorschau im Reiter „SEPA-Export“ zeigt, woraus sich die Gutschrift eines Einzugs zusammensetzt: je Einzugsdatum nach Beitrag, Aufnahmegebühr und sonstigen Beiträgen sowie nach Kategorie. Als CSV ohne Namen herunterladbar, etwa zum Aufteilen der Sammelgutschrift in der Buchhaltung.
- **Hinweis auf die Zusatz-App „Vereinsbuchhaltung“** eines anderen Entwicklers, solange sie nicht aktiviert ist. Eine eigene Finanzbuchhaltung bauen wir nicht.

---

## [1.10.0] - 2026-11-09

### ✨ Neu
- **Logo in E-Mails:** Im Reiter „Verein“ lässt sich die Adresse eines öffentlich erreichbaren Logos hinterlegen. Es erscheint am Ende der E-Mails des Vereins.

---

## [1.9.0] - 2026-11-09

### ✨ Neu
- **Mitgliedsbestätigung per E-Mail:** Der Verein legt Betreff und Text mit Platzhaltern für Mitglieds- und Vereinsdaten fest. Verschickt wird nur auf Wunsch, beim Anlegen per Häkchen oder über das Menü des Mitglieds, beim Import nie. Die IBAN des Mitglieds erscheint nur gekürzt.

---

## [1.8.0] - 2026-11-09

### ✨ Neu
- **Bestandsmeldung:** Im Dashboard zeigt eine neue Auswertung die Mitglieder nach Jahrgang und Geschlecht zum Stichtag und erzeugt die XML-Datei der DOSB-Schnittstelle zum Hochladen beim Landessportbund.
- **Geschlecht:** neues optionales Feld am Mitglied, auch im CSV-Export und Import. Ist nichts eingetragen, nimmt die Auswertung die Anrede.
- **Gruppen beim Anlegen:** Ein neues Mitglied lässt sich direkt Gruppen zuordnen.

### 🔧 Geändert
- Abfragen sind nur noch beim Löschen farbig hervorgehoben; alle anderen Bestätigungen bleiben neutral.

---

## [1.7.0] - 2026-11-09

### ✨ Neu
- **Aufnahmegebühr:** Eine Beitragskategorie kann eine einmalige Aufnahmegebühr haben. Der Beitragslauf legt sie als eigenen Beitrag an, einmalig und nur für Mitglieder,
  die im Beitragsjahr eingetreten sind.
- **Eigener Verwendungszweck:** Je Kategorie lässt sich der Text für Beitrag und Lastschrift festlegen, `{period}` oder `{zeitraum}` wird durch den Abrechnungszeitraum ersetzt.
- **Vorschau des Beitragslaufs:** Sie zeigt nun auch, wer im nächsten Jahr die Altersstufe wechselt.

### 🔧 Geändert
- **Eine Lastschrift je Konto und Tag:** Der SEPA-Export fasst nun alle Beiträge eines Mitglieds mit demselben Einzugsdatum zusammen, auch ohne Beitragszahler. Bisher entstand je Beitrag eine eigene Lastschrift.

---

## [1.6.0] - 2026-11-08

### ✨ Neu
- **Zahlungsintervalle:** Je Beitragskategorie lässt sich wählen, ob jährlich, halbjährlich, vierteljährlich oder monatlich gezahlt wird. Der eingetragene Betrag
  gilt je Zahlung, also etwa 5 € monatlich oder 60 € jährlich; das gilt auch für Altersstufen.
- **Beitragslauf:** Sobald es Kategorien mit kürzerem Intervall gibt, wählt man den Abrechnungsmonat und bei gemischten Intervallen, welche in den Lauf gehören.
  Jeder Zeitraum wird einmal abgerechnet, auch wenn eine Kategorie zwischendurch das Intervall wechselt.

---

## [1.5.0] - 2026-11-08

### ✨ Neu
- **Gruppen:** Neuer Reiter für Gruppen innerhalb des Vereins, etwa Trainingsgruppen. Ein Mitglied kann in keiner, einer oder mehreren Gruppen sein. Ein- und
  Austritt werden je Aufenthalt festgehalten, auch wenn jemand wieder eintritt. Die Mitgliederliste zeigt die aktuellen Gruppen und lässt sich danach filtern.
  Die Gruppen stehen auch in „Meine Daten“ und in der Datenauskunft.

---

## [1.4.0] - 2026-11-08

### ✨ Neu
- **Beiträge nach Alter:** Eine Beitragskategorie kann nach Alter gestaffelt sein, etwa 0 bis 5 Jahre frei, ab 6 Jahren 10 €, ab 18 Jahren 25 €. Der Beitragslauf
  wählt die Stufe nach dem Alter, das ein Mitglied am Stichtag des Beitragsjahres erreicht hat (Standard 31.12., je Kategorie einstellbar). Mitglieder ohne
  Geburtsdatum meldet er mit Grund, statt einen Betrag zu raten.
- **Vorschau des Beitragslaufs:** Sie zeigt die Altersstufe und führt auf, wer gegenüber dem Vorjahr die Stufe gewechselt hat.

---

## [1.3.0] - 2026-11-08

### ✨ Neu
- **Beitragszahler:** Im Mitgliederformular lässt sich wählen, wer den Beitrag eines Mitglieds zahlt, etwa ein Elternteil für Partner und Kinder. Alle bleiben
  eigenständige Mitglieder mit eigenen Beiträgen. Der SEPA-Export zieht die Beiträge je Einzugsdatum als eine Lastschrift vom Konto des Zahlers ein, der
  Verwendungszweck nennt die Personen. Mahnschreiben gehen gesammelt an den Zahler.
- **„SEPA-Mandat liegt in Papierform vor“:** neues Häkchen beim Mandat, auch im CSV-Export und Import. Ist kein Unterschriftsdatum eingetragen, nimmt der
  SEPA-Export das Eintrittsdatum.

---

## [1.2.0] - 2026-11-08

### ✨ Geändert
- **Mitglied entfernen löscht keine Beiträge mehr.** Sie bleiben als Nachweis in der Beitragsliste, mit dem Namen und dem Zusatz
  „(entfernt)“, auch wenn die Person ganz gelöscht wird. Offene und überfällige Beiträge werden dabei storniert, das
  Protokoll hält die Anzahl fest. Beitragslauf, SEPA-Export und Mahnwesen berücksichtigen die Person nicht mehr.
- Beim Löschen eines Vereins gehen auch die Beiträge ehemaliger Mitglieder verloren; der Dialog sagt das.

### ✨ Neu
- **Ehrenmitglieder:** neues Häkchen im Mitgliederformular. Ehrenmitglieder bekommen im Beitragslauf keinen Beitrag; ein zweites
  Häkchen „Zahlt freiwillig Beitrag“ rechnet sie trotzdem normal nach ihrer Beitragskategorie ab. Beide Angaben stehen auch im
  CSV-Export und werden beim Import erkannt.

---

## [1.1.1] - 2026-11-08

### 🐛 Korrigiert
- Rollen ohne Finanzrecht: Die Datenauskunft eines Mitglieds enthielt dessen Beiträge, obwohl dafür „Mitglieder ansehen“
  reichte. Sie kommen jetzt nur noch mit dem Recht „Finanzen ansehen“ mit, sonst vermerkt die Datei das.
- Das Dashboard zeigte solchen Rollen eine Fehlermeldung statt ihrer Zahlen; jetzt erscheinen sie ohne die Beitragszahlen.

---

## [1.1.0] - 2026-11-08

### ✨ Neu
- **Telefonnummer** je Person: neues Feld im Mitgliederformular (freier Text, höchstens 50 Zeichen). Sie erscheint in der
  Mitgliederliste, unter
  „Meine Daten“, in der Datenauskunft und im CSV-Export; der Import erkennt Spalten wie Telefon, Telefonnummer, Tel, Mobil
  oder Handy. Beim Anonymisieren wird sie entfernt, im Protokoll steht sie wie andere persönliche Angaben nie im Klartext.
- **Suche in der Mitgliederliste:** nach Name, E-Mail, Telefon, Adresse oder Mitgliedsnummer, innerhalb der gewählten
  Kategorie (Aktiv, Ehemalig, Alle). Mehrere Wörter dürfen in beliebiger Reihenfolge stehen, Groß-/Kleinschreibung und
  Umlaute spielen keine Rolle („muller“ findet „Müller“).

### 🔧 Technik
- Abhängigkeiten nach neuen Hinweisen von `npm audit` aktualisiert (u. a. `dompurify`, `follow-redirects`, `vite`, `minimatch`).

---

## [1.0.0] - 2026-10-13

Erste Version für den Nextcloud App Store, funktional wie 0.22.0-beta.

### 🔧 Technik
- Versionsnummer ohne Beta-Zusatz, damit die App auch Instanzen auf dem stabilen Update-Kanal angeboten wird.
- Abhängigkeiten im Frontend aktualisiert (`dompurify` 3.4.16, `source-map-js` 1.2.2) nach Hinweisen von `npm audit`.

---

## [0.22.0-beta] - 2026-10-04

### ✨ Neu
- **Eintrittsjahr beitragsfrei:** neues Häkchen im Mitgliederformular. Ist es gesetzt, überspringt der Beitragslauf
  dieses Mitglied nur für das Jahr des Eintritts (mit Begründung in der Vorschau); jedes Jahr danach wird wie gewohnt
  abgerechnet. Geht der anteiligen Berechnung vor, falls beides gleichzeitig aktiv ist.

---

## [0.21.0-beta] - 2026-09-29

### ✨ Neu
- **Vorabankündigung der SEPA-Lastschrift per E-Mail – freiwillig.** In der Vorschau des SEPA-Exports gibt es einen
  eigenen Abschnitt „Vorabankündigung (freiwillig)“. Ein Klick schickt jedem Mitglied im Einzug eine E-Mail mit
  Betrag, Verwendungszweck und Datum je Buchung, Gläubiger-ID, Mandatsreferenz und den letzten vier Stellen der IBAN.
  Der Export funktioniert genauso ohne: Wer lieber mit der Beitragsrechnung, in der Satzung oder auf Papier ankündigt,
  muss nichts ändern.
- **Einzugsdatum wählbar (optional):** Leer bleibt alles wie bisher (frühestmögliches Datum). Ein gewähltes Datum gilt
  für Vorschau, Vorabankündigung und Datei gleichermaßen; nach dem Versand der Ankündigung übernimmt der Export dieses
  Datum automatisch. Zu frühe Daten lehnt die App mit dem frühestmöglichen Termin ab.
- Hinweis (ohne Sperre), wenn bis zum Einzug weniger als 14 Tage bleiben – kürzere Fristen können im Mandat oder in der
  Satzung vereinbart sein. Mitglieder ohne E-Mail-Adresse oder mit gescheiterter E-Mail werden mit Namen genannt.
- Versand wie bei den Mahnschreiben über den Nextcloud-Mailserver mit Absendername und Antwortadresse des Vereins; das
  Protokoll hält Datum und Anzahl fest.

### 🔧 Technik
- Gemeinsamer `ClubMailer` für alle E-Mails an Mitglieder, gemeinsame Anrede (`L10n\Greeting`). Glossar: „advance
  notice“ für Vorabankündigung.

---

## [0.20.0-beta] - 2026-09-29

### ✨ Neu
- **Mahnschreiben per E-Mail:** Im Mahnwesen ist „Schreiben per E-Mail verschicken, wo eine E-Mail-Adresse bekannt ist“
  angehakt. Nach dem Lauf bekommt jede Person mit Adresse eine E-Mail mit kurzem Text (Beiträge, offener Betrag,
  Bankverbindung, Frist – derselbe Wortlaut wie im Brief) und ihr Schreiben als PDF-Anhang. Wer keine Adresse hat oder
  wessen E-Mail nicht zugestellt werden konnte, landet automatisch im PDF zum Drucken; die Vorschau zeigt vorher je
  Person die Zustellung.
- Versendet wird über den Mailserver, den die Nextcloud-Administration unter **Verwaltungseinstellungen → Grundeinstellungen
  → E-Mail-Server** einrichtet (mit Test-Mail dort). Die App speichert keine Zugangsdaten. Im Reiter „Verein“ gibt es dazu
  **Absendername** und **Antwortadresse** je Verein.
- Das Protokoll zählt verschickte, gescheiterte und nicht zustellbare E-Mails (ohne Adressen); der technische Grund eines
  Fehlers steht im Nextcloud-Log.

---

## [0.19.3-beta] - 2026-09-29

Jede Seite und jeder Dialog in einer echten Nextcloud 34 durchgeklickt (englisch und deutsch, 1600, 1440, 1280, 1024
und 390 Pixel breit) und alles behoben, was dabei auffiel.

### ✨ Bedienung
- Mitglieder-, Beitrags-, Rollen-, Konto- und Kategorielisten: „Bearbeiten“ bleibt sichtbar, alle anderen Aktionen
  (Deaktivieren, Datenauskunft, Aus Verein entfernen, Anonymisieren, Löschen) stehen im Menü „…“. Eine Zeile ist wieder
  eine Zeile hoch statt vier gestapelter Knöpfe.
- Die Formulare „Mitglied hinzufügen“ und „Beitrag hinzufügen“ öffnen sich erst auf Knopfdruck über der Liste; die Liste
  hat dadurch die volle Breite. Die Spalte „Status“ ist in „Funktion“ aufgegangen (angezeigt wird nur, was nicht einfach
  „aktiv“ ist).
- Mitglieder- und Beitragsliste: wird die Liste zu breit, scrollt sie seitlich, die Aktionen bleiben rechts stehen.
- Finanzen: Beitragslauf und Mahnwesen stehen nebeneinander über der Beitragsliste statt darunter; Fälligkeit ist ein
  Datum ohne Uhrzeit.
- Dashboard: Kennzahlen in einer Reihe, Diagramme und Listen über die volle Breite (vorher lief der Jubiläumstext aus
  seiner Karte). Die Kachel „Mitglieder“ zählt die aktiven Mitglieder wie die Mitgliederliste.
- Bestätigungen für Löschen und Entfernen haben einen roten Knopf; Schließen mit X oder Escape zählt als „Abbrechen“.
- Rollen: Berechtigungen mit lesbarem Namen („Mitglieder ansehen“) statt nur `verein.member.view`.
- Einheitliche Überschriftengrößen in allen Reitern, weniger Rand auf dem Handy.

### 🐛 Korrigiert
- Mitglied bearbeiten: die Felder BIC und Mandatsreferenz fehlten, wenn sie noch leer waren (ebenso Bezeichnung, BIC und
  Gläubiger-ID beim Bearbeiten eines Kontos) - sie ließen sich also nie nachtragen.
- Mitgliederwachstum im Dashboard: zählte, wann ein Datensatz angelegt wurde, statt Ein- und Austrittsdatum; nach dem
  Erfassen oder Importieren sprang die Kurve von 0 auf alle.
- Tabellen liefen über den Rand der Seite hinaus (Nextcloud verbietet Zeilenumbrüche in Tabellen); das Formular
  überlagerte Felder mit Auswahllisten; Klassennamen wie `warning` und `loading` kollidierten mit Nextcloud (gelber
  Hintergrund, doppelter Ladekreisel).
- Englischer Hinweis bei einem gelöschten Nextcloud-Konto lautete „bank account missing“; jetzt „account no longer
  exists“ („Konto existiert nicht mehr“).
- Platzhalter im Reiter „Verein“ waren fest deutsch.

### 📷 App Store
- Fünf Bildschirmfotos (Beispielverein, erfundene Daten) in `docs/screenshots/`, in der `info.xml` eingetragen.

---

## [0.19.2-beta] - 2026-09-29

### ⚡ Schneller
- Die App lädt beim Öffnen 1,26 MB JavaScript (306 KB komprimiert) statt 3,4 MB (774 KB): Statistik-Diagramme,
  Nextclouds Dateiauswahl und die Datums-Sprachdateien kommen erst, wenn sie gebraucht werden. Bisher war alles in eine
  Datei gezwungen. In einer echten Nextcloud 34 mit englischem und deutschem Konto durchgeklickt.
- Der SEPA-Export lädt die Mitglieder des Vereins mit zwei Datenbankabfragen statt mit zwei Abfragen je offenem Beitrag.

### 🔧 Technik
- Der JavaScript-Minifier nutzt keine „unsafe“-Optionen mehr (sie können Vergleiche und Rechnungen verändern).
- Vier nie aufgerufene Datenbank-Methoden entfernt.

### 🐛 Korrigiert
- SEPA-Export: zwischen „Gläubiger-ID:“ und dem Wert fehlte das Leerzeichen.

---

## [0.19.1-beta] - 2026-09-29

### 🌐 Übersetzungen
- Die deutsche Übersetzung duzt jetzt durchgehend; bisher mischte sie „du“ und „Sie“. Das gilt auch für die
  Mahnschreiben: Anrede mit Vornamen („Liebe Erika,“, „Lieber Max,“, ohne Vornamen „Hallo Mustermann,“), Gruß „Viele
  Grüße“. Englische Schreiben bleiben bei „Dear Ms Mustermann,“.

### 🔧 Technik
- CI und Release bauen das Frontend mit Node 24 (LTS) statt 22; die Nextcloud-Bibliotheken verlangen inzwischen
  Node 24. Ein zusätzlicher CI-Job baut schon mit Node 26, das am 28.10.2026 LTS wird (Node 25 bekommt seit Juni 2026
  keine Updates mehr und wird übersprungen). `package.json` nennt die unterstützten Node-Versionen.

---

## [0.19.0-beta] - 2026-09-29

Englisch auf Veröffentlichungsniveau, Datum und Beträge nach Spracheinstellung, PDFs mit allen Schriftzeichen.

### 🌐 Übersetzungen
- Alle englischen Texte (Oberfläche, Meldungen, Mahnschreiben, PDFs, Import-Hilfe) nach einem festen Glossar überarbeitet
  (`docs/GLOSSARY.md`): ein Begriff je Fachbegriff – *club*, *position* statt „club role“ für die Vereinsfunktion,
  *fee category* statt „fee rate“, *payment reminders* statt „dunning“, *audit log*, *account* statt „user“, *Email*,
  *date of birth*, *date joined/left*, Anrede *Mr/Ms/Mx/Company*, amerikanische Schreibweise, typografische
  Anführungszeichen. Ein Test liest die verbotenen Wörter aus dem Glossar und prüft Stilregeln.
- Die App heißt auf Englisch „Club Management“ (Menü „Clubs“), auf Deutsch weiter „Vereinsverwaltung“/„Verein“;
  `info.xml` hat Name, Kurzbeschreibung und Beschreibung auf Englisch und Deutsch sowie Links zur Dokumentation.
- Nicht übersetzbare Stellen beseitigt: Die Anrede erschien unter „Meine Daten“ und in der Mitgliederliste als
  gespeicherter deutscher Wert, Nextcloud-Protokolleinträge waren deutsch (jetzt englisch wie in Nextcloud üblich),
  ungenutzte deutsche Konstanten entfernt.
- Deutsch vereinheitlicht: „Beitrag“ statt „Gebühr“, „CSV-Export“/„PDF-Export“, Reiter „Verein“ statt „Vereine“.

### ✨ Neu
- Datum und Beträge erscheinen im Format der Spracheinstellung: in der Oberfläche nach dem Gebietsschema des Kontos
  (€1,234.50 / 12/1/2026 bzw. 1.234,50 € / 1.12.2026), in Mahnschreiben und PDFs in der Dokumentsprache. Bisher überall
  fest deutsch; die SEPA-Vorschau zeigte Datumsangaben sogar im Datenbankformat (2026-12-01).
- PDFs nutzen die Schrift DejaVu Sans: Namen wie „Łukasz“ oder kyrillische erscheinen jetzt richtig (bisher „?ukasz“).
  Zu lange Texte in Tabellenzellen werden gestaucht statt überzulaufen.
- Der CSV-Export schreibt Anrede und Funktion als Bezeichnung („Ms“, „Board“ bzw. „Frau“, „Vorstand“) statt der internen
  Werte; der Import erkennt die englischen Spaltennamen und Werte (Title, Date of birth, Date joined, Position, Fee
  category, Mr/Ms/Mx/Company, Board …), ein englischer Export lässt sich also wieder importieren.
- Der Jahresbeitrag einer Kategorie wird als Zahl eingegeben (Eingabefeld nach Spracheinstellung).

### 🐛 Korrigiert
- Der Import nahm die Funktion „Board“ nicht an, obwohl die Fehlermeldung sie vorschlug.
- Die PDF-Mitgliederliste konnte Namen mitten in einem Umlaut abschneiden (Kürzen nach Bytes statt nach Zeichen).
- Die heruntergeladenen Mahnschreiben hießen im Browser immer `mahnschreiben_….pdf`; jetzt nennt sie der Server in der
  Sprache der Schreiben.

---

## [0.18.12-beta] - 2026-09-29

Installation ohne Kommandozeile und ohne Hürden durch die Server-Umgebung.

### ✨ Neu
- Das Release-Archiv `verein-v….tar.gz` lässt sich ohne Kommandozeile installieren: entpacken, per SFTP/FTP nach
  `custom_apps/` hochladen, unter „Apps“ aktivieren. Die Anleitung (`docs/INSTALLATION.md`, README) beschreibt diesen Weg,
  die Ordner für Docker und Snap, das Aktualisieren und typische Fehler (z. B. „Source code“ statt Archiv hochgeladen).
- Das Archiv ist mit 1,4 MB deutlich kleiner: TCPDF ohne Beispiele und ohne die ungenutzten Schriften.

### 🐛 Korrigiert
- Hat eine andere installierte App ebenfalls die PDF-Bibliothek TCPDF geladen, brach der PDF-Export mit einem PHP-Fehler
  ab; jetzt wird die schon geladene benutzt.
- `composer.json` verlangte PHP 8.1, unterstützt ist 8.2 bis 8.5; das Archiv wird jetzt mit PHP 8.2 gebaut, damit keine
  Abhängigkeit hineinkommt, die nur mit neuerem PHP läuft.

### 🧪 Tests
- Neuer CI-Job: Das Release-Archiv wird mit demselben Skript wie beim Release gebaut (`scripts/build-archive.sh`), in einen
  separaten `custom_apps`-Ordner einer frischen Nextcloud 33 und 35 entpackt und aktiviert - ohne Composer, npm oder
  Quellcode auf dem Server. Danach laufen der Smoke-Test (inkl. PDF) und die Hintergrundjobs über Webcron statt
  System-Cron.

---

## [0.18.11-beta] - 2026-09-29

SEPA-Datei gegen das offizielle Schema und die Regeln der Banken geprüft; Einzug nie vor der Fälligkeit.

### ✨ Neu
- Beiträge werden nie vor ihrer Fälligkeit eingezogen. Bisher gingen alle offenen Beiträge zum selben Datum an die Bank,
  auch ein Jahresbeitrag, der erst im Dezember fällig ist. Jetzt: Schon fällige Beiträge werden zum frühesten
  Einzugsdatum eingezogen, Beiträge, die bis 14 Tage danach fällig werden, an ihrem Fälligkeitstag (bzw. dem nächsten
  Bankarbeitstag, in der Datei als eigener Block). Später fällige bleiben mit dem Grund „noch nicht fällig“ offen und
  kommen mit einem späteren Export. Die Vorschau zeigt das Einzugsdatum je Beitrag.

### 🐛 Korrigiert
- Namen und Verwendungszweck stehen jetzt im SEPA-Zeichensatz: Umlaute werden ausgeschrieben (ä → ae, ß → ss), „&“ wird
  zu „+“, andere Sonderzeichen und Emojis entfallen. Bisher gingen sie unverändert in die Datei, was Banken je nach
  Software ablehnen oder verstümmeln.
- Die Kontrollsumme wird in Cent gerechnet; vorher konnte sie bei vielen Beiträgen durch Rundung von der Summe der
  Einzelbeträge abweichen, und die Bank lehnt dann die ganze Datei ab.
- Jede Datei hat eine eigene Nachrichten-ID (mit Verein und Zufallsanteil); zwei Exporte in derselben Sekunde hatten
  dieselbe, die Bank weist eine schon bekannte ID als Duplikat ab.
- Das Einzugsdatum liegt fünf Bankarbeitstage (TARGET2) in der Zukunft, nicht mehr fünf Kalendertage: Wochenenden,
  Neujahr, Karfreitag, Ostermontag, 1. Mai und die Weihnachtstage werden übersprungen. Die Vorschau zeigt es an.
- IBAN, BIC und Gläubiger-ID des Vereinskontos werden ohne Leerzeichen und in Großbuchstaben geschrieben (bisher nur die
  IBAN des Mitglieds) und vor dem Export geprüft; eine ungültige Angabe bricht mit einer Meldung ab.
- Beiträge, die die Bank ablehnen würde, werden nicht mehr in die Datei geschrieben, sondern wie fehlende Mandate mit Grund
  gemeldet: Betrag 0 oder negativ, ungültige IBAN oder BIC, Unterschriftsdatum ungültig oder in der Zukunft,
  Mandatsreferenz mit unzulässigen Zeichen. Ein einziger solcher Datensatz ließ bisher die ganze Datei scheitern.
- Die Datei enthält jetzt die Entgeltregelung `SLEV`, wie es das SEPA-Regelwerk vorsieht.
- Die IBAN-Prüfung braucht die PHP-Erweiterung bcmath nicht mehr (Nextcloud setzt sie nicht voraus; ohne sie brach die
  Prüfung mit einem Fehler ab).

### 🧪 Tests
- Die erzeugte Datei wird in der CI gegen das offizielle ISO-20022-Schema pain.008.001.02 geprüft, mit absichtlich
  schwierigen Daten (Umlaute, Emojis, überlange Namen, Kleinbuchstaben und Leerzeichen in IBAN/BIC, Cent-Beträge).

---

## [0.18.10-beta] - 2026-09-26

Befunde aus dem Nachtest von SEPA-Export, Deaktivieren, Selbstauskunft und Sicherung.

### 🐛 Korrigiert
- Das Anonymisieren einer Person erscheint jetzt im Reiter „Protokoll“ jedes Vereins, in dem sie Mitglied war (bisher
  wurde es ohne Verein gespeichert und war nirgends sichtbar).
- Die Datenauskunft einer Person meldet `"linked": false`, wenn sie mit keinem Nextcloud-Konto verknüpft ist (bisher
  immer `true`).
- `occ verein:backup:restore`: die Übersicht vor dem Wiederherstellen ist jetzt wie der Rest des Befehls englisch.
- Der Dateiname der Datenauskunft folgt der Sprache des Nutzers.
- Beim Speichern der Vereinsdaten oder der „Automatischen Rechte“ wurden unveränderte automatische Rechte als Änderung
  protokolliert; jetzt nur echte Änderungen, mit altem und neuem Wert.
- Der Reiter „Protokoll“ zeigte die Uhrzeit in UTC (zwei Stunden zu früh im Sommer); jetzt die Ortszeit.

---

## [0.18.8-beta] - 2026-09-26

### 🌐 Übersetzungen
- Übersetzbar: Mahnschreiben, die PDF-Exporte der Mitglieder- und Gebührenliste, der Verwendungszweck im SEPA-Export und
  der Standardtext „Mitgliedsbeitrag <Jahr>“ im Beitragslauf. Diese Dokumente kommen in der Sprache der Nextcloud-Instanz,
  wenn der Administrator eine festgelegt hat (`default_language` oder `force_language` in der config.php); dann sehen die
  Briefe gleich aus, egal wer sie druckt. Ohne diese Einstellung gilt die Sprache dessen, der sie erstellt.
- Damit ist die App vollständig übersetzbar; Deutsch ist die mitgelieferte Übersetzung.

### 🐛 Korrigiert
- Der PDF-Export der Mitglieder- und Gebührenliste bekam keine Zeitzone und benannte die Datei nach der UTC-Zeit;
  jetzt wie überall die lokale Zeit.
- Im PDF der Gebührenliste erscheint der Status „storniert“ jetzt übersetzt statt als „cancelled“.
- Im PDF der Mitgliederliste steht in der Spalte „Rolle“ jetzt Mitglied, Kassierer oder Vorstand statt der internen Werte „member“ oder „admin“.

---

## [0.18.7-beta] - 2026-09-26

### 🌐 Übersetzungen
- Übersetzbar: alle Meldungen des Servers – Fehlermeldungen und Prüfhinweise, Gründe im Beitragslauf, Mahnwesen,
  SEPA-Export und Import, die Spaltenköpfe des CSV-Exports, die Monatsnamen im Dashboard sowie Name und Termine des
  Vereinskalenders. Sie kommen in der Sprache des Nutzers.
- Der CSV-Export schreibt bei englischer Sprache englische Spaltenköpfe; der Import erkennt beide.
- Die Spaltenköpfe des Beitrags-Exports waren englisch („Member ID“, „Amount“ …) und sind jetzt deutsch.
- Die `occ`-Befehle für Sicherungen antworten jetzt englisch, wie die Befehle von Nextcloud selbst.
- Noch deutsch: PDF-Exporte, Mahnschreiben und der Verwendungszweck im SEPA-Export – sie folgen als Nächstes, in der
  Standardsprache der Nextcloud.

---

## [0.18.6-beta] - 2026-09-26

### 🌐 Übersetzungen
- Übersetzbar: Navigation, Dashboard, Verein (Vereinsdaten, Bankkonten, Beitragskategorien, automatische Rechte),
  Rollen, Meine Daten und Änderungsprotokoll. Damit ist die gesamte Oberfläche übersetzbar; offen sind noch die Texte
  des Servers (Fehlermeldungen, PDF, Mahnschreiben).
- Mengenangaben („1 Eintrag“, „1 Jahr dabei“) nutzen korrekte Einzahl/Mehrzahl. Im Rollen-Hinweis ist die Hervorhebung
  des Vereinsnamens entfallen (lässt sich nicht sicher übersetzen).

### 🐛 Korrigiert
- Der Hinweis zum Vereinskalender im Dashboard beschrieb noch den alten, freigegebenen Kalender („unter Weitere
  Kalender aktivieren“). Er beschreibt jetzt den schreibgeschützten App-Kalender für die unter „Verein“ eingetragenen Gruppen.

---

## [0.18.5-beta] - 2026-09-26

### 🌐 Übersetzungen
- Übersetzbar: Finanzen (Gebührenliste, neue Gebühr, Status), Beitragslauf und SEPA-Export. Mengenangaben („1 Beitrag
  erzeugt“, „1 Beitrag als bezahlt markiert“) nutzen jetzt korrekte Einzahl/Mehrzahl; der Wortlaut ist sonst unverändert.

---

## [0.18.4-beta] - 2026-09-26

### 🌐 Übersetzungen
- Übersetzbar: Mitgliederverwaltung (Formular, Liste, Übernahme aus anderem Verein, Bestätigungen) und der CSV-Import.
  Anreden werden weiterhin als „Herr/Frau/Divers/Firma“ gespeichert (sie stehen so in Briefen); übersetzt wird nur die Anzeige
  in der Auswahl. Mengenangaben („1 Mitglied importiert“) nutzen jetzt korrekte Einzahl/Mehrzahl.

---

## [0.18.3-beta] - 2026-09-26

### 🌐 Übersetzungen
- Übersetzbar: Hinweisfenster, Export-Knöpfe (jetzt ganze Sätze statt zusammengesetzter Teile), Sicherungen und der
  Anonymisieren-Dialog. Im Anonymisieren-Dialog sind zwei Hervorhebungen innerhalb von Sätzen entfallen (sie lassen sich
  nicht sicher übersetzen); der Wortlaut ist unverändert.

---

## [0.18.2-beta] - 2026-09-26

Beginn der Übersetzbarkeit.

### 🌐 Übersetzungen
- Grundlage nach Nextcloud-Konvention: englische Quelltexte, die deutsche Oberfläche kommt als Übersetzung aus
  `l10n/de.json` (für „Du“ und „Sie“). Für deutsche Nutzer ändert sich nichts.
- Umgestellt: die Bestätigungsdialoge und das Mahnwesen. Die übrigen Bereiche folgen.
- `scripts/l10n.php` findet alle übersetzbaren Texte, prüft, dass jeder eine deutsche Übersetzung hat, und erzeugt die
  Dateien, die Nextcloud im Browser lädt; ein Test verhindert fehlende Übersetzungen. `l10n/` ist Teil des Release-Archivs.

---

## [0.18.1-beta] - 2026-09-26

Nextcloud-Dialoge und das richtige „heute“.

### ✨ Geändert
- **Rückfragen im Nextcloud-Stil:** Alle 12 Bestätigungen (Löschen, Entfernen, Deaktivieren, Beitragslauf, Mahnlauf, Import,
  „als bezahlt markieren“, Rollen entziehen …) nutzen jetzt Nextclouds eigenen Dialog statt des Browser-Fensters – mit
  Überschrift, einem Knopf, der die Aktion benennt („Löschen“, „Entfernen“ …), und roter Darstellung bei Löschaktionen.

### 🐛 Behoben
- **„Heute“ ist jetzt der lokale Tag.** Nextcloud rechnet intern in UTC; kurz nach Mitternacht (in Deutschland bis 1 bzw. 2 Uhr)
  galt deshalb noch der Vortag – für „Überfällige markieren“, Datum und Frist der Mahnschreiben, Einzugsdatum und Zeitangaben
  der SEPA-Datei, Exportdatum und Dateinamen. Die App nutzt dafür jetzt Nextclouds Uhr und die Zeitzone des Nutzers bzw. der
  Instanz. Zeitstempel in der Datenbank bleiben wie in Nextcloud UTC.

---

## [0.18.0-beta] - 2026-09-26

Der Vereinskalender kommt jetzt über Nextclouds offizielle Schnittstelle für App-Kalender.

### ✨ Geändert
- **Vereinskalender als App-Kalender** (`OCP\Calendar\ICalendarProvider`): Der Kalender „Vereinstermine <Verein>“ wird bei jedem
  Abruf aus den Mitgliederdaten erzeugt, statt Termine als Kopie in einem geteilten Kalender zu speichern. Wer in einer der
  Kalendergruppen des Vereins ist, sieht ihn automatisch in der Kalender-App und auf dem Handy (CalDAV), nur lesend. Deaktivieren,
  Austritt, Tod und Anonymisieren wirken sofort; es gibt keine zweite Kopie der Geburtsdaten mehr und keine vergessenen Termine
  (im alten Kalender der Test-Instanz stand noch der Termin einer längst gelöschten Person).
- Die App braucht dafür keine internen Klassen der Nextcloud-Kalender-App mehr – ein Nextcloud-Update kann den Kalender nicht
  mehr unbemerkt brechen.
- **Beim Update** löscht die App einmalig den bisherigen gespeicherten Kalender samt Terminen und Freigaben
  (Reparaturschritt `RemoveLegacyCalendars`). Scheitert das, bleibt er stehen und der Grund steht im Update-Protokoll.

### 🐛 Behoben
- `appinfo/info.xml` entsprach nicht Nextclouds Schema (Reihenfolge der Abschnitte) – der App Store hätte die App abgelehnt.
  Die CI prüft das jetzt.
- Unter PHP 8.4 und neuer schrieb Nextcloud bei jeder abgelehnten oder ungültigen Anfrage eine Deprecation-Meldung als
  Fehler ins Log (implizit nullbarer Parameter in `ValidationException`/`PermissionDeniedException`). Die CI scheitert jetzt an
  solchen Deprecations und an Warnungen der App im Nextcloud-Log.

### 🔧 Technik
- CI: der App-Kalender (sichtbar nur für Gruppenmitglieder, Termine per CalDAV, Schreiben abgewiesen, keine Log-Warnungen) und
  das Entfernen eines alten Kalenders laufen auf Nextcloud 33, 34 und 35 mit allen Datenbanken.
- `sabre/vobject` nur als Entwicklungsabhängigkeit (für Tests); zur Laufzeit nutzt die App die Kopie aus Nextcloud.

---

## [0.17.1-beta] - 2026-09-26

Lizenzangaben je Datei und ehrliche, geprüfte Kompatibilität.

### 📦 Kompatibilität
- **Nextcloud 33 bis 35, PHP 8.2 bis 8.5.** Bisher stand in `info.xml` Nextcloud 27–34 und PHP ab 8.1, getestet war aber
  nur Nextcloud 34 mit MySQL; Nextcloud 35 war sogar ausgeschlossen, die App ließ sich dort nicht installieren.
- Neue CI: installiert echte Nextcloud 33, 34 und 35 auf SQLite, MySQL, MariaDB und PostgreSQL, aktiviert die App,
  prüft Import, Beitragslauf, Mahnwesen mit PDF, Protokoll, Anonymisieren und Sicherung gegen die echte Datenbank,
  stellt HTTP-Anfragen als Admin und als Nicht-Admin und spielt eine Sicherung per `occ` zurück. Die Unit-Tests laufen
  gegen die Schnittstellen von Nextcloud 33 (älteste unterstützte Version).
- Der Frontend-Build funktioniert jetzt auch innerhalb eines Nextcloud-Quellbaums (eigene `tsconfig.json`).

### ⚖️ Lizenz
- Jede Datei nennt Urheber und Lizenz (SPDX, [REUSE](https://reuse.software), in der CI geprüft). Dateien aus dem
  Ursprungsprojekt tragen wieder dessen Urheberhinweis und stehen wie dort unter AGPL-3.0-only, neue Dateien unter
  AGPL-3.0-or-later. Neu: `AUTHORS.md`, `LICENSES/`, `REUSE.toml`; das Release-Archiv enthält sie.

---

## [0.17.0-beta] - 2026-09-26

Mitgliederimport aus CSV und Mahnwesen.

### ✨ Neu
- **Mitglieder aus CSV importieren** (Reiter „Mitglieder“ → „CSV importieren“, Recht „Mitglieder verwalten“): Die Datei wird
  zuerst nur geprüft; jede Zeile zeigt „bereit“, „schon vorhanden“ oder „fehlerhaft“ mit Grund. Erkannt werden Semikolon,
  Komma und Tab, UTF-8 und Windows-1252 (Excel), deutsche und englische Spaltennamen einschließlich des eigenen
  Mitglieder-Exports, Datumsangaben als TT.MM.JJJJ, TT.MM.JJ oder JJJJ-MM-TT, IBAN mit Leerzeichen, Beitragskategorien über
  ihren Namen. Doppelte (im Verein oder in der Datei) werden nicht angelegt; gleicher Name mit verschiedenem Geburtsdatum
  gilt als zwei Personen. Eine Funktion wie „Vorstand“ wird nur mit dem Recht „Rollen verwalten“ übernommen, eine
  Verknüpfung mit einem Nextcloud-Konto nie. Importiert wird in Paketen mit Fortschrittsanzeige.
- **Mahnwesen** (Reiter „Finanzen“, Recht „Finanzen bearbeiten“): Für Beiträge, deren Fälligkeit eine einstellbare Zeit
  zurückliegt, entsteht ein Schreiben je Person – Zahlungserinnerung, 1. Mahnung, 2. und letzte Mahnung. Wer vor kurzem
  schon ein Schreiben bekam, deaktiviert oder anonymisiert ist oder die letzte Stufe erreicht hat, wird mit Grund
  übersprungen. Die Schreiben kommen als PDF für Fensterumschläge (Absender, Anschrift, Beitragsliste, Frist,
  Bankverbindung des Vereins, Verwendungszweck) und lassen sich erneut herunterladen. Die Beitragsliste zeigt die Mahnstufe,
  das Protokoll jeden Mahnlauf.

### 🔧 Technik
- Migration `Version020009`: `verein_fees.dunning_level`, `verein_fees.last_dunned_at`.
- Neue Endpunkte: `POST /members/import/preview`, `POST /members/import`, `POST /dunning/preview`, `POST /dunning`,
  `GET /dunning/letters` (siehe `docs/API.md`).
- Doku: In `CLAUDE.md` fehlte seit 0.15.1 ein Stück von Regel 7 (`AuditLogEntry::$entityId`).

---

## [0.16.1-beta] - 2026-09-25

Oberfläche für die Datenschutz-Funktionen.

### ✨ Neu
- **Reiter „Protokoll“** (Recht „Änderungsprotokoll einsehen“): wer hat wann was geändert, neueste zuerst, 100 Einträge je
  Seite mit „Ältere Einträge laden“, Filter nach Bereich (Person, Mitgliedschaft, Beitrag, Beitragslauf …). Änderungen
  werden lesbar dargestellt („Straße: geändert (Inhalt nicht protokolliert)“, „Status: offen → bezahlt“); personenbezogene
  Inhalte stehen wie bisher nie im Klartext. Namen erscheinen nur, wenn man auch Mitglieder ansehen darf.
- **Anonymisieren in der Mitgliederliste** (Recht „Rollen verwalten“, nur bei Ehemaligen): Der Dialog erklärt, was ersetzt
  wird und was erhalten bleibt, und lässt sich erst bestätigen, wenn der vollständige Name eingetippt ist. Ist die Person
  in einem anderen Verein noch aktiv, lehnt der Server ab und die Meldung wird angezeigt. Anonymisierte Personen tragen
  das Kennzeichen „Anonymisiert“.
- **Datenauskunft** in der Mitgliederliste: lädt alle gespeicherten Daten einer Person in diesem Verein als JSON-Datei
  (Auskunft nach Art. 15 DSGVO) für Personen, die „Meine Daten“ nicht selbst nutzen können.

### 🔧 Technik
- `GET /audit-log`: Blättern über `beforeId`, Antwort mit `hasMore` und der Erlaubnisliste `safeFields`; einheitliche
  Fehlerbehandlung wie bei den anderen Endpunkten (sie fehlte hier).
- 0.16.0-beta war nur ein interner Testbuild (die Version musste für den Browser-Cache erneut erhöht werden).

---

## [0.15.1-beta] - 2026-09-25

### 🐛 Behoben
- **Sammelaktionen meldeten „Interner Fehler“, obwohl sie ausgeführt waren**, und landeten nicht im Änderungsprotokoll:
  Beitragslauf, „als bezahlt markieren“ (nach dem SEPA-Export), „Überfällige markieren“ und das Entziehen aller Rollen
  eines Kontos. Diese Aktionen protokollieren mit Datensatz-Nummer 0; weil 0 auch der Startwert des Feldes war, schrieb
  Nextcloud die Spalte nicht mit, und MySQL lehnte den Protokolleintrag ab (`entity_id` hat keinen Standardwert). Die
  Daten selbst waren zu dem Zeitpunkt schon gespeichert, nur die Antwort war ein Fehler. Seit 0.12.0 vorhanden, beim
  Live-Test der anteiligen Beiträge gefunden. Ein Test (`EntityInsertTest`) hält es fest.

---

## [0.15.0-beta] - 2026-09-25

Anteilige Beiträge im Beitragslauf.

### ✨ Neu
- **Anteilige Beiträge bei Eintritt im laufenden Jahr:** Der Beitragslauf hat die Option „Anteilig bei Eintritt im
  Beitragsjahr“ (Parameter `prorata` bei `POST /fee-run/preview` und `POST /fee-run`). Ist sie gesetzt, zahlt, wer im
  Beitragsjahr eingetreten ist, nur die Monate ab dem Eintrittsmonat (einschließlich) bis Dezember: Jahresbeitrag × Monate / 12,
  auf Cent gerundet (Eintritt im Oktober bei 24 € = 3/12 = 6,00 €). Eintritt im Januar, in einem früheren Jahr oder ohne
  Eintrittsdatum zählt als ganzes Jahr. Ergibt die Rechnung 0,00 €, wird die Person mit Grund übersprungen. Die Vorschau zeigt
  bei anteiligen Beiträgen „anteilig n/12 von <Jahresbetrag>“. Ohne die Option ändert sich nichts (voller Jahresbeitrag).
- Das Änderungsprotokoll des Beitragslaufs vermerkt, ob anteilig gerechnet wurde.

---

## [0.14.0-beta] - 2026-10-01

Datenschutz vervollständigt (Löschen/Anonymisieren, Admin-Export, Protokoll-Redaktion).

### ✨ Neu
- **Anonymisieren statt löschen:** `POST /members/{id}/anonymize` (Recht „Rollen verwalten“) ersetzt Name,
  Anschrift, E-Mail, IBAN/BIC, Geburtsdatum und Konto-Verknüpfung einer Person durch Platzhalter. Beiträge und
  SEPA-Historie bleiben erhalten. Geht erst, wenn die Person überall ausgetreten oder verstorben ist. Die Person
  muss außerdem Mitglied des aufrufenden Vereins sein (sonst 404) - sonst könnte jeder Inhaber von „Rollen
  verwalten" in irgendeinem Verein jede Person eines fremden Vereins anonymisieren.
- **Admin-Datenexport:** `GET /members/{id}/export` liefert die gleiche JSON-Auskunft wie die Selbstauskunft,
  für Personen, die sich nicht selbst anmelden können (Art. 15 DSGVO), mit demselben Recht wie die normale
  Mitgliederansicht. Wie beim Anonymisieren muss die Person Mitglied des aufrufenden Vereins sein (sonst 404),
  und der Export enthält nur die Mitgliedschaft und die Beiträge dieses Vereins, nicht die anderer Vereine der
  Person.
- **Änderungsprotokoll ohne Klartext:** Personenbezogene Felder werden im Protokoll nur noch als „geändert“
  vermerkt, nicht mit Inhalt - als Erlaubnisliste, nicht als Sperrliste (`AuditLogService::SAFE_FIELDS`): für
  Mitglieder nur `id`, `role`, `joinDate`, `leaveDate`, `foundingMember`, `deactivated`, `deceased`, `clubId` im
  Klartext, alles andere geschwärzt - auch abgeleitete Felder wie `fullName`, `mandateReference`, `mandateFile`
  (der Pfad enthält oft den Namen) oder `age`, die eine Sperrliste leicht übersieht. Beim Anonymisieren werden
  auch ältere, schon gespeicherte Einträge der Person nachträglich redigiert (`AuditLogService::scrubEntity()`).

### 🔧 Technik
- Migration `Version020008`: `verein_members.anonymized_at`.
- Doku: Die getesteten Versionen sind korrigiert (Test-Instanz: PHP 8.5, MySQL 8.4 statt MariaDB; Unit-Tests in der CI mit PHP 8.3).
- CI: Die Unit-Tests laufen jetzt auf PHP 8.3 und 8.5 (Matrix in `.github/workflows/tests.yml`).

---

## [0.13.0-beta] - 2026-09-30

Aufräumen und Vorbereitung auf die Veröffentlichung.

### 🐛 Fehlerbehandlung
- Einheitliche Fehlerantworten: 400 bei ungültiger Eingabe oder verletzter Regel, 404 bei nicht gefundenen Datensätzen (vorher oft 500), 403 bei fehlendem Recht, 503 bei fehlender Server-Voraussetzung (z. B. TCPDF), 500 nur bei unerwarteten Fehlern.
- Unerwartete Fehler zeigen dem Nutzer nur noch „Interner Fehler“; Datenbank- und Ausnahmetexte stehen im Nextcloud-Log und nicht mehr im Browser. Ein Test verhindert, dass Controller wieder Ausnahmetexte durchreichen.
- Ein fehlgeschlagener CSV- oder PDF-Export liefert eine JSON-Fehlermeldung statt einer Datei `error.txt`.

### 🔧 Betrieb
- **Installationen in einem Unterordner** (z. B. `/nextcloud`) und ohne „schöne URLs“ funktionieren: Die Oberfläche bekommt die Adresse der Nextcloud von der Seite mitgeteilt, statt eine Installation im Hauptverzeichnis der Domain anzunehmen.
- Die alte Rollenseite in den Nextcloud-Administrationseinstellungen ist entfernt (sie sendete kein CSRF-Token und ist durch den Reiter „Rollen“ in der App ersetzt).

### 🧹 Aufgeräumt
- Ein nie verwendeter Platzhalter `RoleService::hasPermission()` (lieferte immer „erlaubt“), Rechtevorlagen für Musik-/Sportvereine mit nicht geprüften Rechten und die zugehörige Route `/roles/club/{clubType}` entfernt.
- Toter Code entfernt: ein nie angebundener PDF- und SEPA-Exporter (pain.001), ungenutzte Validierungsklassen, ein nicht erreichbarer Admin-Controller, nicht eingebundene Vorlagen und Oberflächen-Dateien, die alte `database.xml` und die ungültige Upstream-Signatur `signature.json`.
- Veraltete Upstream-Dokumente (Statusberichte, Release-Notizen, Handbücher, Wiki, PDF-Roadmap) entfernt. Neu geschrieben: README, Installationsanleitung, Planung, Beitragsregeln, Sicherheitshinweise. Die API-Übersicht (`docs/API.md`) wird aus dem Code erzeugt und per Test aktuell gehalten.
- Die nicht lauffähigen Integrationstests aus dem Upstream-Projekt entfernt.
- Frontend-Werkzeuge aktualisiert (Vite 7); `npm audit` und `composer audit` melden keine Schwachstellen mehr. Ungenutzte Abhängigkeiten entfernt.
- `info.xml`: Projektadressen, PHP-Mindestversion (8.1).

---

## [0.12.0-beta] - 2026-09-29

Erster Teil von Datenschutz (Roadmap-Punkt 4): Mitglieder deaktivieren, Änderungsprotokoll.

### ✨ Neu
- **Mitglieder deaktivieren/aktivieren** (`verein.role.manage`, wie eine Rollenänderung). Ein deaktiviertes Mitglied wird aus dem Beitragslauf und dem SEPA-Export ausgenommen (mit Grund gemeldet), bekommt keine neuen Beiträge, hat keine Geburtstags-/Jubiläumstermine im Kalender mehr und erhält keine automatisch abgeleiteten Rechte; explizit zugewiesene Rollen bleiben. Nichts wird gelöscht.
- **Änderungsprotokoll** (`verein_audit_log`): erfasst wer wann was geändert hat, mit Feld-Diff, für Mitglieder/Mitgliedschaften, Beiträge, Beitragskategorien, Vereine (inkl. Bankkonten, Rollen-Mapping) und Rollen/Zuweisungen. Abrufbar per API (`verein.audit.view`).
- **Aufbewahrung:** Einträge zu personenbezogenen Daten (Mitglieder, Mitgliedschaften, Beiträge, Rollenzuweisungen) 10 Jahre, alle übrigen 30 Tage; ein täglicher Hintergrundjob räumt auf.
- Das Änderungsprotokoll ist Teil der Sicherung; ältere Sicherungen ohne diese Tabelle lassen sich weiter zurückspielen (das Protokoll bleibt dann unberührt).

### 🔒 Sicherheit
- Die neuen schreibenden Endpunkte verlangen das CSRF-Token.

### 📋 Noch offen (Rest von Punkt 4)
- Mitglieder löschen/anonymisieren (zurückgestellt: Aufbewahrungspflicht für Buchhaltungsbelege).
- Datenexport einer Person durch einen Admin (bisher nur die Selbstauskunft, `/me/export`).

---

## [0.11.2-beta] - 2026-09-25

### 🐛 Behoben
- Sicherungsliste: fünf Einträge sichtbar, dann Scrollen (die globale Tabellen-Regel der App überschrieb die Zeilenhöhe).

---

## [0.11.1-beta] - 2026-09-25

### 🐛 Behoben
- Die Sicherungsliste zeigte wegen fremder Tabellen-Styles nur etwa 4 statt 5 Einträge vor dem Scrollen.

---

## [0.11.0-beta] - 2026-09-25

### ✨ Neu
- **Wiederherstellung aus einer Sicherung** per `occ verein:backup:restore <Dateiname oder Pfad>` (zeigt vorher Zeilenzahlen jetzt/Sicherung, fragt nach, legt automatisch eine Sicherung des aktuellen Stands an und ersetzt alle Vereinsdaten in einer Transaktion; bei einem Fehler bleibt alles unverändert). `occ verein:backup:list` listet die Sicherungen.
- Die Liste der Sicherungen zeigt 5 Einträge, darüber wird gescrollt.

---

## [0.10.0-beta] - 2026-09-25

### ✨ Neu
- **Automatische Sicherung:** täglich (Nextcloud-Hintergrundjob) werden alle Vereinstabellen als komprimierte JSON-Datei im App-Datenordner gesichert. Sicherungen älter als 30 Tage werden gelöscht (mindestens die neuesten 7 bleiben immer, höchstens 100).
- Im Reiter „Verein“ (nur Nextcloud-Administratoren): Liste der Sicherungen, „Jetzt sichern“ und Download.
- Läuft ohne `mysqldump` oder Shell und damit auf jeder von Nextcloud unterstützten Datenbank.

---

## [0.9.2-beta] - 2026-09-25

### 🔒 Sicherheit
- Schreibende Endpunkte (Mitglieder, Beiträge, Beitragslauf, Rollenzuweisung) verlangen wieder das CSRF-Token. Vorher war es überall abgeschaltet; ein Test verhindert das künftig.
- CSV-Export schützt vor Formelinjektion: Text, der mit `=`, `+`, `-` oder `@` beginnt, wird mit einem Apostroph entschärft.
- Rollen lassen sich nur noch an existierende Nextcloud-Konten vergeben.

---

## [0.9.1-beta] - 2026-09-25

### 🐛 Behoben
- Die Suche im Dropdown „Verknüpftes Nextcloud-Konto“ und die vereinsübergreifende Personensuche fanden nichts: `api.get()` gab die Suchparameter nicht weiter.

---

## [0.9.0-beta] - 2026-09-25

Stand dieses Forks (mehrere Vereine, Rechte, Beiträge). Die älteren Einträge unten stammen vom Upstream-Projekt.

### ✨ Neu
- **Mehrere Vereine:** Verein → Mitgliedschaft ← Person. Eine Person kann in mehreren Vereinen sein, mit eigenem Eintritt, eigener Funktion und eigenem SEPA-Mandat. Je Verein mehrere Bankkonten (IBAN, BIC, Gläubiger-ID).
- **Rechte je Verein:** jeder Endpunkt mit `#[RequirePermission]`, Vereinsauswahl im Kopf der App, Übergreifende Suche nur für Personen, die beide Vereine verwalten.
- **Automatische Rechte:** Vereinsfunktion (Mitglied/Kassierer/Vorstand) wird je Verein einer App-Rolle zugeordnet; gilt nur für aktive Mitglieder mit verknüpftem Nextcloud-Konto.
- **Nextcloud-Konto mit Mitglied verknüpfen** per Dropdown mit Namensvorschlägen.
- **Selbstauskunft „Meine Daten“** (nur lesend) inkl. JSON-Download.
- **SEPA-Lastschrift je Verein und Konto:** Mandatsdaten (Referenz, Datum, Datei im Team-Ordner) je Mitgliedschaft; nicht einziehbare Beiträge werden mit Grund gemeldet; nach dem Export können genau die exportierten Beiträge als bezahlt markiert werden.
- **Beitragskategorien** je Verein (0 € = beitragsfrei) und **Beitragslauf** mit Vorschau, wiederholbar ohne Doppelbuchungen.
- **„Überfällige markieren“** für offene Beiträge mit abgelaufener Fälligkeit.
- **Kalender je Verein**, nur intern mit festgelegten Nextcloud-Gruppen geteilt.
- E-Mail-Adresse von Mitgliedern ist optional.

### 🐛 Behoben
- Rechteprüfung wurde von Nextcloud ignoriert (Rückgabewert der Middleware); sie wirft jetzt eine Ausnahme.
- SEPA-Export übersprang Beiträge ohne IBAN stillschweigend.
- Beitragsfreie Kategorien (0 €) ließen sich nicht speichern.
- Massen-Statusänderungen liefen zeilenweise und brauchten Minuten; jetzt eine SQL-Anweisung.

### 🔧 Technik
- 280 Unit-Tests (PHPUnit 10, `nextcloud/ocp`-Stubs), CI in `.github/workflows/tests.yml`.
- Migrationen `Version0200xx`; `CLAUDE.md` und `docs/ARCHITEKTUR.md` für Mitarbeitende.

---

## Vor dem Fork (Upstream)

Die Versionen 0.1.0-alpha bis 0.2.x stammen aus dem Ursprungsprojekt [Wacken2012/nextcloud-verein](https://github.com/Wacken2012/nextcloud-verein) (Mitgliederverwaltung, Rollen, CSV/PDF-Export, Datenvalidierung). Der Code wurde seitdem für mehrere Vereine, Rechte je Verein, SEPA-Lastschrift und Beitragsläufe grundlegend umgebaut; die Änderungen davor sind im Verlauf des Ursprungsprojekts nachzulesen.
