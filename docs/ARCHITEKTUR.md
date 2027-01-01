# Architektur der Vereinsverwaltung

Diese Übersicht ist für Menschen gedacht, die am Projekt mitarbeiten. Für Claude Code gibt es zusätzlich
die `CLAUDE.md` im Hauptverzeichnis.

## Grundgedanke
Ein **Verein** steht ganz oben. Mitglieder hängen nicht direkt am Verein, sondern über eine
**Mitgliedschaft**. So kann dieselbe **Person** in mehreren Vereinen sein, mit je eigenem Eintrittsdatum,
eigener Funktion und eigenem SEPA-Mandat.

```
Verein ──< Mitgliedschaft >── Person ── (optional) Nextcloud-Konto
  │              │
  │              └─ Funktion, Eintritt/Austritt, Gründungsmitglied, SEPA-Mandat
  ├──< Bankkonto  (IBAN, BIC, Gläubiger-ID)
  ├──< Beitrag    (Betrag, Status, Fälligkeit, gehört zu Person + Verein)
  └──< Rollenzuweisung (Nextcloud-Benutzer + App-Rolle, je Verein)
```

| Tabelle | Inhalt |
|---|---|
| `verein_clubs` | Name (eindeutig), Team-Ordner, Kalendergruppen, Adressbuch-Gruppen und -Zusatzfelder, Zuordnung „Vereinsfunktion → App-Rolle“ |
| `verein_payment_links` | Zahlungslinks von Mollie je Beitrag, mit Status |
| `verein_donations` | Online-Spenden von Mitgliedern; ohne `paid_at` noch nicht bezahlt |
| `verein_club_accounts` | Bankkonten eines Vereins, ein Standardkonto |
| `verein_members` | Personen: Anschrift, Geburtsdatum, eigene IBAN/BIC, verknüpftes Nextcloud-Konto, `anonymized_at` (siehe „Anonymisieren“) |
| `verein_memberships` | Person × Verein: Funktion, Eintritt, Austritt (Datum oder `leave_unknown`: ausgetreten, Datum unbekannt), Mandat (Referenz, Datum, Datei), eigene Mitgliedsnummer (`member_number`, je Verein eindeutig, geprüft im `MemberService`) |
| `verein_fee_rates` | Beitragskategorien eines Vereins (Name, Betrag je Zahlung oder Altersstufen als JSON mit Stichtag, Zahlungsintervall, eine Standardkategorie; 0 € = beitragsfrei) |
| `verein_fees` | Beiträge je Person und Verein; `period` kennzeichnet Beiträge aus dem Beitragslauf (2026, 2026-H1, 2026-Q1 oder 2026-03), `dunning_level` (0-3) und `last_dunned_at` das Mahnwesen; `group_id`: Gruppe, zu der ein Beitrag gehört (leer = eigener Beitrag des Mitglieds) |
| `verein_roles` | Rollendefinitionen (gelten für alle Vereine, nur Nextcloud-Admins ändern sie) |
| `verein_clubs.offices` / `verein_memberships.office` | Ämter: Liste des Vereins (JSON) und das Amt einer Mitgliedschaft (muss in der Liste stehen, wird in deren Schreibweise gespeichert). Reine Bezeichnung ohne Rechte. |
| `verein_user_roles` | wer hat welche Rolle in welchem Verein; `group_ids` (JSON, leer = ganzer Verein): nur für die Mitglieder dieser Gruppen (Abteilungsleitungen). Eine solche Zuweisung gibt nur `verein.member.view`/`verein.member.manage` weiter (`RoleService::SCOPABLE_PERMISSIONS`), und zwar für alle, die gerade in einer der Gruppen sind; `MemberScope` filtert Mitgliederliste, Einzelansicht, Gruppen, Statistik, Exporte, Datenauskunft und Bestandsmeldung, alles andere (Gruppen anlegen, Import, Übernahme aus anderen Vereinen) braucht das Recht für den ganzen Verein. |
| `verein_groups` | Gruppen eines Vereins, z. B. Trainingsgruppen (keine Nextcloud-Gruppen, die meisten Mitglieder haben kein Konto); `nc_group`: verbundene Nextcloud-Gruppe (siehe „Verbundene Nextcloud-Gruppen“); `fee_rate_id`: Beitragskategorie, die Mitglieder der Gruppe zusätzlich zahlen |
| `verein_group_members` | je Aufenthalt eines Mitglieds in einer Gruppe eine Zeile mit Ein- und Austritt; Zeiträume derselben Person in derselben Gruppe dürfen sich nicht überschneiden; der letzte Tag zählt noch mit (`ClubGroupMember::isCurrent()`, für Anzeige, Zählung und Rechte der Abteilungsleitungen gleich); `fee_rate_id`: eigene Beitragskategorie des Mitglieds in dieser Gruppe statt der der Gruppe (leer = die der Gruppe) |
| `verein_nc_access` | welches Konto die App selbst in welche Nextcloud-Gruppe aufgenommen hat; nur diese nimmt sie wieder heraus. Beschreibt die laufende Nextcloud, steht deshalb nicht in Sicherungen (`BackupService::LIVE_TABLES`) |
| `verein_custom_fields` | Eigene Felder eines Vereins: Name, Art (`text`, `longtext`, `number`, `date`, `select`, `multiselect`, `checkbox`), Auswahlmöglichkeiten (JSON), `option_colors` (JSON: Möglichkeit → Farbname aus `CustomField::COLORS`, wie die Farbe aussieht, legt `ChoiceLabels.vue` fest), Pflichtfeld, in der Liste anzeigen, Reihenfolge, `section_id` (leer = kein Bereich) |
| `verein_custom_sections` | Bereiche der eigenen Felder: Name, Reihenfolge, `view_roles`/`edit_roles` (Rollen-IDs als JSON). Felder eines Bereichs sehen nur Rollen aus einer der beiden Listen, ändern nur Rollen aus `edit_roles` (plus `verein.member.manage`); wer `verein.club.manage` hat, sieht alles (`RoleService::sectionRoleIds()`, `CustomFieldService::access()`). Was jemand nicht sehen darf, verlässt den Server nicht (Liste, Formular, CSV-Export, Datenexport eines Mitglieds); Werte nicht änderbarer Felder werden beim Speichern und im Import ignoriert. Nur leere Bereiche lassen sich löschen. |
| `verein_custom_values` | Wert eines eigenen Feldes je Verein und Person, als Text normiert (mehrzeiliger Text bis 5000 Zeichen mit `\n`, Zahl mit Punkt, Datum JJJJ-MM-TT, Mehrfachauswahl als JSON-Liste in der Reihenfolge der Möglichkeiten, Ja/Nein als „1“); gelöscht bei Austritt aus dem Verein, beim Anonymisieren und mit dem Feld |
| `verein_audit_log` | Änderungsprotokoll: wer hat wann was geändert (siehe „Änderungsprotokoll“) |

## Rechte
Drei Quellen, die sich addieren:
1. **Nextcloud-Administratoren** dürfen alles in allen Vereinen.
2. **Manuell zugewiesene Rollen** (Reiter „Rollen“), immer für einen bestimmten Verein.
3. **Automatische Rechte:** Im Reiter „Verein“ wird je Vereinsfunktion (Mitglied / Kassierer / Vorstand) eine
   App-Rolle festgelegt. Wer im Mitgliederformular mit einem Nextcloud-Konto verknüpft ist und eine *aktive*
   Mitgliedschaft hat, bekommt diese Rolle automatisch. Die Rechte enden mit dem Tag nach dem Austrittsdatum (ein
   künftiges Datum wirkt erst dann) oder sofort bei Tod bzw. Austritt mit unbekanntem Datum.
   Ohne eingerichtete Zuordnung passiert nichts.

Wird ein Nextcloud-Konto gelöscht, entfernt `Listener\UserDeletedListener` seine Rollenzuweisungen und die Verknüpfung mit der
Person (`RoleService::forgetUser()`); der Mitgliedsdatensatz bleibt. Sonst bekäme ein später neu angelegtes Konto mit
demselben Benutzernamen die Rechte und „Meine Daten“ der früheren Person.

**Konten für neue Mitglieder** (`MemberAccountService`, `verein_clubs.account_group`): Legt ein Nextcloud-Administrator im Reiter
„Verein“ eine Nextcloud-Gruppe fest, bekommt jedes einzeln angelegte Mitglied ein Nextcloud-Konto in dieser Gruppe. Leer = aus.
- Nur beim Anlegen im Mitgliederformular (`MemberController::create()`), nicht beim CSV-Import und nicht beim Übernehmen aus
  einem anderen Verein. Ausgetretene und Verstorbene bekommen keins.
- Nur Nextcloud-Administratoren ändern die Gruppe (`PUT /clubs/{clubId}/account-group`), denn eine Gruppe kann Rechte geben; `admin`
  ist immer ausgeschlossen, auch beim Verwenden. Stellt ein Nicht-Administrator eine Sicherung wieder her, bleibt die aktuelle Gruppe.
- Gibt es schon genau ein Konto mit der E-Mail-Adresse, wird es nur verknüpft, wenn die anlegende Person „Rollen verwalten“ darf und
  das Konto noch niemandem gehört. Die Meldung nennt das Konto: Nextcloud prüft selbst eingetragene E-Mail-Adressen nicht.
- Der Anmeldename ist `vorname.nachname`; ist er vergeben, `vorname.nachname.zufallswort`. Er ist zufällig, wenn Nextcloud so eingestellt ist
  (`newUser.generateUserID`; andere Nutzer können Anmeldenamen sehen). Die Person bekommt eine E-Mail des Vereins (`ClubMailer`) mit einem
  7 Tage gültigen Link zum Setzen des Passworts (`IVerificationToken`, wie „Passwort vergessen“); niemand sonst sieht ein Passwort.
- Das Konto entsteht erst, wenn das Mitglied gespeichert ist. Klappt es nicht, bleibt das Mitglied, und die Meldung nennt den Grund.
- Beim Austritt bleiben Konto und Gruppe bestehen; nur die Rechte in der App enden.

**Verbundene Nextcloud-Gruppen** (`NextcloudGroupService`, `verein_groups.nc_group`): Eine Gruppe des Vereins lässt sich mit einer
Nextcloud-Gruppe verbinden. Wer gerade in der Gruppe ist und ein verknüpftes Konto hat, ist dann auch in der Nextcloud-Gruppe und
bekommt, was ihr in Nextcloud freigegeben ist (Decks, Teamordner, Collectives, …).
- Verbinden und trennen darf, wer „Verein verwalten“ darf: eine neue Nextcloud-Gruppe („Verein – Gruppe“, nie eine vorhandene gleichen
  Namens) oder eine, deren Gruppenverwalter die Person in Nextcloud ist. Nextcloud-Administratoren können jede Gruppe verbinden außer
  `admin`. Die anlegende Person wird nicht Gruppenverwalter, denn das gäbe Rechte an den Konten.
- Danach entscheidet, wer Mitglieder der Gruppe verwalten darf (auch eine Abteilungsleitung), wer in die Nextcloud-Gruppe kommt.
- Nur in eine Richtung, vom Verein zu Nextcloud. Die App merkt sich in `verein_nc_access`, wen sie aufgenommen hat, und nimmt nur diese
  Konten wieder heraus; von Hand Hinzugefügte bleiben. Wer von Hand entfernt wurde, aber noch in der Gruppe des Vereins ist, kommt wieder hinein.
- Herausgenommen wird, wer die Gruppe oder den Verein verlässt, verstirbt, deaktiviert ist oder dessen Konto nicht mehr verknüpft ist;
  ebenso alle Aufgenommenen, wenn die Verbindung getrennt oder die Gruppe des Vereins gelöscht wird. Die Nextcloud-Gruppe selbst bleibt.
- Abgeglichen wird nach jeder Änderung in der App (`NextcloudGroupMiddleware`) und alle 15 Minuten (`NextcloudGroupJob`, für Ein- und
  Austritte an einem Datum). Fehler stehen im Log und halten die Änderung nicht auf.
- Wird die Nextcloud-Gruppe gelöscht, endet die Verbindung (`NextcloudGroupListener`), damit eine spätere Gruppe gleichen Namens sie nicht erbt.
- Stellt ein Nicht-Administrator eine Sicherung wieder her, bleiben die aktuellen Verbindungen (gleiche Gruppe, gleicher Name); andere entfallen.

Damit sich niemand selbst befördert, dürfen **Funktion und Konto-Verknüpfung nur ändern, wer „Rollen verwalten“
darf**. Vereine anlegen/löschen und Rollendefinitionen ändern dürfen nur Nextcloud-Administratoren.

Eine Person ist ein Datensatz für alle ihre Vereine. Deshalb sperrt das Mitgliederformular (`MemberController::lockedFields()`):
- die Konto-Verknüpfung, wenn man nicht in **allen** Vereinen der Person Rollen verwalten darf,
- Austrittsdatum, „Datum unbekannt“ und „verstorben“ ohne „Rollen verwalten“, sobald ein Konto verknüpft ist (sie beenden Rechte),
- IBAN/BIC, E-Mail und „verstorben“, wenn man die Person nicht in allen ihren Vereinen verwalten darf,
- für Abteilungsleitungen die Beitragsfelder immer und Bankdaten/Mandat ohne das Recht `verein.member.bank`.
Gesperrte Felder behalten ihren gespeicherten Wert, das Formular zeigt sie nur an.
Aus demselben Grund entfernt ein Mitglied mit verknüpftem Konto aus dem Verein (`DELETE /members/{id}`) nur, wer Rollen verwalten darf: Entfernen beendet die Rechte aus der Mitgliedschaft genauso wie ein Austrittsdatum.

Jeder Endpunkt ist mit `#[RequirePermission('verein.…')]` geschützt; ein Test stellt sicher, dass keiner
vergessen wird. Rechte: `verein.member.view/manage`, `verein.finance.read/write/delete/export`,
`verein.member.bank` (Bankdaten und Mandat: Lesen und, für Abteilungsleitungen, Ändern; wer den ganzen Verein verwaltet, hat beides ohnehin, `MemberScope::bankMemberIds()`; wer Mitglieder nur ansehen darf, bekommt IBAN/BIC/Mandat weder in Liste, Detail, CSV noch Datenexport, #101), `verein.sepa.export`, `verein.role.manage`, `verein.club.manage`, `verein.audit.view`, `verein.backup.restore` (Sicherungen; wirkt nur bei genau einem Verein und zusammen mit `verein.role.manage`, sonst nur Nextcloud-Administratoren, siehe `BackupAccess`).

## Gleichzeitige Änderungen an Mitgliedern
Jedes Mitglied hat eine Revision (`Member::revision()`, ein Fingerabdruck aller gespeicherten Felder der Person und der
Mitgliedschaft in diesem Verein, ohne berechnete Werte wie das Alter und ohne die eigenen Felder). Die Mitglieder-JSON
enthält sie als `revision`, `GET /members/{id}` zusätzlich als `ETag`. Schickt ein Client sie beim Ändern als `If-Match`
mit, sperrt `MemberService` Person und Mitgliedschaft (No-op-UPDATE wie beim Beitragslauf), vergleicht und schreibt in
einer Transaktion; passt sie nicht mehr, kommt 412 und nichts wird geschrieben. Das Mitgliederformular schickt sie immer
mit. Für Werkzeuge, die nur Kündigungen verarbeiten, ändert `PUT /members/{id}/leave-date` allein das Austrittsdatum
(#68) mit denselben Sperrregeln wie das Formular (bei verknüpftem Konto nur mit „Rollen verwalten“).

Anlegen, Entfernen und Anonymisieren schreiben in mehrere Tabellen und laufen deshalb samt den eigenen Feldern in einer
Transaktion (`MemberService::atomically()`): entweder alles oder nichts. Entfernen sperrt dabei den Verein, damit ein
gleichzeitiger Beitragslauf oder SEPA-Export dem Mitglied keinen Beitrag mehr hinterlässt. Auch einen Verein löscht
`ClubService::delete()` in einer Transaktion.

Beiträge haben ebenso eine `revision` (`Fee::revision()`, in `GET /finance`). Das Beitragsformular schickt sie beim Speichern
mit; `FeeService::update()` sperrt den Verein, vergleicht und antwortet mit 412, wenn der Beitrag inzwischen geändert wurde
(z. B. als bezahlt markiert oder per SEPA exportiert). Sonst würde ein altes Formular ihn wieder auf
„offen“ setzen und er würde ein zweites Mal eingezogen.

Das Bezahldatum (`paid_date`) setzt jeder Weg, der einen Beitrag auf „bezahlt“ stellt, auch das Formular; verlässt er den
Status wieder, wird es gelöscht. Anders als die übrigen Zeitstempel ist es Ortszeit (`Clock`), weil Menschen den Tag lesen. Aus
demselben Grund gibt `MemberMapper` jedem geladenen Mitglied den örtlichen Tag mit: Alter und Mitgliedsjahre zählen danach.

## Mehrere Mitglieder auf einmal ändern
`POST /members/bulk` (#75, `MemberBulkService`) ändert für eine Liste von Mitgliedern ein eigenes Feld, fügt sie einer
Gruppe hinzu oder setzt die Beitragskategorie. Vorschau und Ausführung sind derselbe Lauf in einer Transaktion; die
Vorschau wird am Ende zurückgerollt, damit sie genau zeigt, was die Ausführung täte. Pro Mitglied kommt „geändert“,
„unverändert“ oder „nicht möglich“ mit Grund; Validierungsfehler eines Mitglieds überspringen nur dieses, alles andere
rollt den ganzen Lauf zurück. Die Rechte entsprechen dem Einzelbearbeiten: erreichbare Mitglieder aus `MemberScope`
(sonst „nicht gefunden“), Gruppen nur die eigenen, Beitragskategorie nur mit dem Recht für den ganzen Verein, eigene Felder
nur die änderbaren aus `CustomFieldService::access()`. Geschrieben wird über die normalen Wege (`saveValues`,
`ClubGroupService::addMember`, `MemberService::setFeeRate` mit Sperre und Protokoll). Höchstens 5000 Mitglieder je Lauf.
Bei einer Mehrfachauswahl bestimmt `mode`, ob die Werte ersetzt (`set`, Standard der API), ergänzt (`add`, Standard im Dialog) oder
entfernt (`remove`) werden; bei `add` und `remove` bleiben die übrigen Werte des Mitglieds stehen (#83).
Welche Mitglieder ausgewählt werden, regeln die Filter der Liste; eigene Regeln braucht die Aktion nicht.

## Mitglieder deaktivieren
Ein Mitglied lässt sich in einem Verein deaktivieren, statt es zu löschen (Reiter „Mitglieder“, Recht „Rollen verwalten“).
Das gilt für die Mitgliedschaft in diesem Verein, nicht für die Person in allen Vereinen. Ein deaktiviertes Mitglied
- wird im Beitragslauf übersprungen (mit Grund „deaktiviert“), bekommt keine neuen Beiträge (auch nicht von Hand),
- wird im SEPA-Export nicht eingezogen (Grund „Mitglied deaktiviert“; bereits offene Beiträge bleiben bestehen),
- hat keine Geburtstags- und Jubiläumstermine mehr im Vereinskalender,
- bekommt keine automatisch aus der Vereinsfunktion abgeleiteten Rechte mehr; explizit zugewiesene Rollen bleiben.
Es wird nichts gelöscht, „Aktivieren“ stellt alles wieder her. Das Recht „Rollen verwalten“ ist nötig, weil sich damit
Rechte entziehen und zurückgeben lassen (eine deaktivierte Person könnte sich sonst selbst wieder aktivieren).
Vorgesehen für ruhende Mitgliedschaften oder laufende Klärungen, nicht als Ersatz für den Austritt.

## Änderungsprotokoll
Jede Änderung an Mitgliedern/Mitgliedschaften, Beiträgen, Beitragskategorien, Vereinen (inkl. Bankkonten,
Rollen-Zuordnung) und Rollen/Zuweisungen (auch das Übernehmen einer Person aus einem anderen Verein) wird protokolliert: wer (Nextcloud-Konto, Anzeigename zum Zeitpunkt
der Änderung), wann, welche Aktion (anlegen/ändern/löschen/deaktivieren/aktivieren/…) und bei Änderungen welche
Felder von welchem auf welchen Wert. Rein anfügend, nichts wird nachträglich bearbeitet.
**Aufbewahrung:** Einträge zu Mitgliedern, Mitgliedschaften, Beiträgen und Rollenzuweisungen (also zu Personen, ihren
Zahlungen und Zugriffsrechten) werden 10 Jahre aufbewahrt, alle übrigen (Vereine, Bankkonten, Beitragskategorien,
Beitragsläufe, Rollendefinitionen) 30 Tage. Ein täglicher Hintergrundjob (`AuditLogCleanupJob`) löscht Abgelaufenes;
die Zuordnung steht in `AuditLogService::LONG_RETENTION_TYPES`. Das Protokoll ist Teil der Sicherung.
**Personenbezogene Felder werden im Protokoll nie im Klartext gespeichert**, nur die Tatsache, dass sich das Feld
geändert hat (`{"redacted": true}` bzw. `true` bei „angelegt“). Umgesetzt als Erlaubnisliste, nicht als Sperrliste
(`AuditLogService::SAFE_FIELDS`): für Mitglieder werden nur `id`, `role`, `joinDate`, `leaveDate`, `foundingMember`,
`deactivated`, `deceased`, `clubId` im Klartext protokolliert, alles andere wird redigiert - auch abgeleitete Felder
wie `fullName`, `mandateReference`, `mandateFile` (der Pfad enthält oft den Namen) oder `age`, die eine Sperrliste
leicht übersieht. Einsehbar je Verein im Reiter „Protokoll“ bzw. über `GET /audit-log` (Recht „Änderungsprotokoll einsehen“), neueste
zuerst, 100 Einträge je Seite (`beforeId` = älteste ID der vorigen Seite, `hasMore` sagt, ob es ältere gibt), filterbar nach
Bereich. Die Antwort enthält die Erlaubnisliste (`safeFields`), damit die Oberfläche ein geschwärztes Feld von einem echten
Ja/Nein-Feld unterscheiden kann, ohne eine eigene Kopie der Liste zu pflegen. Namen von Personen zeigt die Ansicht nur,
wenn man auch Mitglieder ansehen darf (sonst „Person #id“). Einträge ohne Verein (Rollendefinitionen, Anonymisieren)
erscheinen dort nicht.

## Anonymisieren
Statt eine Person zu löschen (`POST /members/{id}/anonymize`, Recht „Rollen verwalten“, wie bei Deaktivieren; die
Person muss laut `MemberController::anonymize()` Mitglied im aufrufenden Verein sein, sonst 404 - sonst könnte jeder
Rolleninhaber irgendeines Vereins jede Person anonymisieren): Name, Anschrift, E-Mail, Telefon, IBAN/BIC, Geburtsdatum und die
Konto-Verknüpfung werden durch Platzhalter ersetzt, `anonymized_at` wird gesetzt. Der Datensatz bleibt bestehen, damit
Beiträge und SEPA-Historie weiter der (jetzt anonymen) Person zuzuordnen sind - eine harte Löschung würde die
Aufbewahrungspflicht der Buchhaltung verletzen. Geht erst, wenn die Person in jedem Verein ausgetreten (oder
verstorben) ist - eine noch aktive Mitgliedschaft braucht die Daten. Ältere Protokolleinträge zu der Person und all
ihren Mitgliedschaften werden beim Anonymisieren nachträglich redigiert (`AuditLogService::scrubEntity()`), nicht nur
künftige. Der Vorgang selbst wird für jeden Verein der Person protokolliert, damit er in jedem Reiter „Protokoll“
erscheint. Es gibt kein Zurück: `anonymized_at` bleibt gesetzt.
**Nicht betroffen:** `mandateReference`/`mandateFile` an der Mitgliedschaft (kann den Namen enthalten) und die
unterschriebene Mandatsdatei in Nextcloud Files selbst - Mandate haben eine eigene Aufbewahrungsfrist. Ebenso nicht
betroffen: Freitext in Beitragsbeschreibungen. In der Oberfläche (Knopf „Anonymisieren“ in der Mitgliederliste, nur bei Ehemaligen und nur mit
„Rollen verwalten“) muss vor dem Auslösen der vollständige Name eingetippt werden - ein normaler Bestätigungsdialog wird
zu leicht weggeklickt. Über die API gibt es die Rückfrage bewusst nicht, das wäre nur Reibung ohne Nutzen. Der Knopf
„Datenauskunft“ daneben lädt `GET /members/{id}/export` als JSON-Datei (für alle, die Mitglieder ansehen dürfen; die Beiträge
nur mit dem Recht „Finanzen ansehen“, sonst steht dort `feesOmitted`).

## Selbstauskunft („Meine Daten“) und Admin-Export
Wer mit einer Person verknüpft ist, sieht seine eigenen Daten, Mitgliedschaften und Beiträge und kann sie als
JSON herunterladen (`GET /me/export`). Das geht ohne Rolle. Es ist bewusst nur lesend (siehe SEPA-Betrugsrisiko bei
selbst geänderten IBANs). Für eine Auskunft nach Art. 15 DSGVO an eine Person, die sich nicht (mehr) selbst anmelden
kann, exportiert `GET /members/{id}/export` dieselben Daten - aber nur Mitgliedschaft und Beiträge **des aufrufenden
Vereins**, nicht die anderer Vereine der Person. Das Recht ist dasselbe wie für die normale Mitgliederansicht
(`verein.member.view`), da es nichts zeigt, was dort nicht ohnehin sichtbar ist; `MemberController::export()` prüft
zuerst mit `find()`, dass die Person überhaupt Mitglied des aufrufenden Vereins ist (404 sonst).
Bereiche eigener Felder haben den Schalter „für das Mitglied sichtbar“ (Standard ja). Felder ausgeschalteter Bereiche fehlen
unter „Meine Daten“ und in dessen Download; der Export durch den Verein enthält sie weiter (nach den Leserechten des Aufrufers).

## Beiträge
- **Mitglied entfernen:** Die Beiträge bleiben als Nachweis in der Beitragsliste, mit dem Namen in `verein_fees.member_name`, auch
  wenn die Person danach ganz gelöscht wird. Offene und überfällige Beiträge werden dabei storniert (Protokoll: Anzahl), also weder
  eingezogen noch gemahnt - aber nur, wenn das ausdrücklich bestätigt wird (`cancelFees=1`, im Dialog das Häkchen
  „Offene Beiträge stornieren“, das nur bei offenen Beiträgen erscheint); ohne Bestätigung lehnt `MemberService::remove()` ab.
  `GET /members/{id}` nennt dafür `openFees` (Anzahl); der Beitragslauf arbeitet ohnehin nur mit Mitgliedern des Vereins. Beim Anonymisieren wird der Name entfernt.
- **Kategorien** (Reiter „Verein“): z. B. Erwachsene 24 €, Jugend 12 €, Ehrenmitglied 0 €. Eine Kategorie ist der Standard;
  jede Mitgliedschaft kann im Mitgliederformular eine eigene Kategorie bekommen.
- **Beitragslauf** (Reiter „Finanzen“): Jahr und Fälligkeit wählen, Vorschau ansehen, erzeugen. Aktive Mitglieder bekommen ihren
  Jahresbeitrag; übersprungen werden Ausgetretene und Verstorbene, spätere Eintritte, Beitragsfreie, Mitglieder ohne Kategorie
  (und ohne Standard), Mitglieder mit Häkchen „Eintrittsjahr beitragsfrei“ (nur für das Eintrittsjahr, siehe unten) sowie alle,
  die für das Jahr schon einen Beitrag haben. Ein Lauf lässt sich deshalb wiederholen.
  Wahlweise **anteilig**: Wer im Beitragsjahr eingetreten ist, zahlt die Monate ab dem Eintrittsmonat (einschließlich) bis
  Dezember (Jahresbeitrag × Monate / 12, auf Cent gerundet). Eintritt im Januar, früher oder ohne Datum = ganzes Jahr, damit
  fehlende Daten nicht zu einem zu niedrigen Beitrag führen. Die Option gilt je Lauf, nicht je Verein (keine gespeicherte
  Einstellung); ein Austritt im Beitragsjahr wird nicht anteilig gerechnet (Ausgetretene bekommen keinen Beitrag).
- **Mandat in Papierform** (`Membership::$mandateOnPaper`): Das Mandat ist Teil des Mitgliedsantrags. Ohne eigenes Unterschriftsdatum nimmt der SEPA-Export
  dann das Eintrittsdatum; fehlt auch das, wird der Beitrag mit Grund gemeldet statt eingezogen.
- **Beitragszahler** (`Membership::$payerMemberId`, Auswahl im Mitgliederformular): Jemand im Verein zahlt für andere (Partner, Kinder); alle bleiben
  eigenständige Mitglieder mit eigenen Beiträgen. Der SEPA-Export zieht ihre Beiträge je Einzugsdatum als eine Lastschrift vom Konto und mit dem Mandat
  des Zahlers ein (Verwendungszweck nennt die Personen), das Mahnwesen schreibt einen Brief an den Zahler (`FeePayer::of()`). Nur eine Ebene; ein
  ausgetretener oder deaktivierter Zahler zählt nicht mehr. Wer den Zahler aus dem Verein entfernt, löst die Bündelung.
- **Mitgliedsbestätigung** (`WelcomeMailService`, Text in `Club::$welcomeSubject`/`$welcomeBody`): nur auf ausdrücklichen Wunsch für ein einzelnes Mitglied, nie automatisch beim Anlegen oder Import. Platzhalter werden in einem Durchgang
  ersetzt, Werte werden also nicht erneut ausgewertet. Die IBAN des Mitglieds erscheint nur gekürzt, weil E-Mail unverschlüsselt ist.
  Eigene Felder als `{feld:Name}`/`{field:Name}`: nur die, die der Absender sieht (`MemberController` gibt `CustomFieldService::access()['visible']` mit); ein für ihn gesperrtes Feld bleibt leer, ein unbekannter Name stehen.
- **Bestandsmeldung** (`AssociationReportService`, DOSB-Schnittstelle „Bestandsdaten“ SV-LSB, Version 1.3): zählt, wer am Stichtag Mitglied ist, nach Jahrgang und Geschlecht. Ohne gespeichertes Geschlecht entscheidet die
  Anrede, sonst „ohne Angabe“; ohne Geburtsdatum wird die Person gemeldet statt gezählt. Mit Verbandscode entsteht neben den A-Zahlen eine B-Meldung mit denselben Zahlen (eine Sparte je Verein).
- **Aufnahmegebühr** (`FeeRate::$joinFee`): eigener Beitrag mit `period` = `join`, einmal je Mitglied, nur für Eintritte im Beitragsjahr; Mitglieder, die im Eintrittsjahr beitragsfrei sind,
  und Ehrenmitglieder zahlen sie nicht. Gleiches Fälligkeitsdatum wie der Mitgliedsbeitrag, damit beides eine Lastschrift wird.
- **Zahlungsintervalle** (`FeeRate::$billingInterval`, `Service\FeePeriod`): Der Betrag der Kategorie gilt je Zahlung, es wird nichts umgerechnet. Der Beitragslauf rechnet den
  Zeitraum ab, in den der gewählte Monat fällt. Bereits abgerechnet ist ein Zeitraum, sobald ein nicht stornierter Beitrag einen seiner Monate abdeckt, damit ein
  Wechsel des Intervalls keine Monate doppelt berechnet.
- **Beiträge nach Alter** (`FeeRate::$ageTiers`, `$ageCutoff`, `Service\AgeGrading`): Stufen als Liste aus „ab Alter“ und Betrag, die erste beginnt bei 0, sodass es
  keine Lücken geben kann. Maßgeblich ist das am Stichtag des Beitragsjahres erreichte Alter (`MM-TT`, Standard 12-31). Ohne lesbares Geburtsdatum meldet der
  Beitragslauf das Mitglied mit Grund. Der Betrag der Stufe läuft danach durch dieselbe Logik wie ein fester Betrag (0 = beitragsfrei, anteilig). Ein Wechsel
  der Stufe innerhalb des Beitragsjahres (etwa ab dem Geburtsmonat) ist bewusst nicht vorgesehen.
- **Ehrenmitglieder** (`Membership::$honoraryMember`, Häkchen im Mitgliederformular) bekommen im Beitragslauf keinen Beitrag. Wer
  freiwillig weiterzahlt (`$honoraryPaysFee`, zweites Häkchen), wird normal nach seiner Beitragskategorie abgerechnet.
- **Eintrittsjahr beitragsfrei** (`Membership::$feeExemptJoinYear`, Häkchen im Mitgliederformular): komplett beitragsfrei,
  aber nur für das Jahr des Eintritts - jedes weitere Jahr wird normal abgerechnet, auch ohne das Häkchen erneut zu setzen.
  Geht der anteiligen Berechnung vor, falls ein Lauf beides gleichzeitig hätte (`FeeRunService::plan()`).
- **Nach dem SEPA-Export** bietet die Seite an, genau die exportierten Beiträge als bezahlt zu markieren (erst nach dem Einreichen bei der Bank).
- **Überfällige markieren** setzt offene Beiträge mit abgelaufener Fälligkeit auf „überfällig“.
- **Mahnwesen** (`DunningService`, Reiter „Finanzen“, Recht „Beiträge bearbeiten“): Beiträge, die offen oder überfällig und seit
  mindestens N Tagen fällig sind, ergeben ein Schreiben je Person mit allen solchen Beiträgen. Stufe = höchste bisherige Stufe
  der Beiträge + 1: Zahlungserinnerung, 1. Mahnung, 2. und letzte Mahnung; danach wird die Person mit Grund übersprungen.
  Ein Lauf sperrt zuerst den Verein (wie der Beitragslauf), zwei gleichzeitige Läufe mahnen also niemanden doppelt.
  Übersprungen werden außerdem deaktivierte (keine Zahlungsvorgänge), anonymisierte und verstorbene Personen (deren Beiträge
  auch nicht beim Zahler, z. B. den Eltern; ebenso beim erneuten Drucken der Schreiben) sowie alle, die innerhalb
  des eingestellten Abstands schon ein Schreiben bekommen haben - ein Lauf lässt sich deshalb gefahrlos wiederholen.
  Vorschau zuerst, der Lauf setzt Stufe und Datum in einer Transaktion (je Stufe eine SQL-Anweisung) und macht offene
  Beiträge überfällig. Die Schreiben (`GET /dunning/letters`, PDF für DIN-Fensterumschläge, sortiert nach Nachname) nennen
  die Bankverbindung des Standardkontos und lassen sich später erneut erzeugen, jeweils mit der aktuellen Stufe. Bezahlte
  Beiträge behalten ihre Stufe als Verlauf.
- **Mahnschreiben per E-Mail** (`DunningMailService`, `POST /dunning/send`, nach dem Lauf für genau dessen Beiträge): je Person
  eine E-Mail mit kurzem Text (dieselben Absätze wie der Brief, `PdfExporter::dunningLetterTexts()`, in Nextclouds
  E-Mail-Vorlage) und ihrem Schreiben als PDF-Anhang. Versendet wird über Nextclouds eigenen Mailserver (öffentliche
  Schnittstelle `IMailer`; eingerichtet von der Nextcloud-Administration unter Grundeinstellungen → E-Mail-Server) mit dessen
  Absenderadresse - die App speichert keine Zugangsdaten und braucht keinen eigenen SMTP-Code. Je Verein kommen nur
  Absendername und Antwortadresse dazu (`verein_clubs.mail_sender_name`, `mail_reply_to`, Reiter „Verein“). Wer keine
  gültige Adresse hat oder wessen E-Mail scheitert, geht nicht verloren: deren Beitrags-IDs kommen als `printFeeIds` zurück,
  die Oberfläche lädt genau diese Schreiben als PDF. Der Grund eines Fehlers (SMTP-Antwort) steht nur im Nextcloud-Log, das
  Protokoll zählt verschickt/gescheitert/ohne Adresse (Aktion `dunning_email`, keine Adressen).
- Alle E-Mails an Mitglieder (Mahnschreiben, Vorabankündigung) laufen über `ClubMailer`: Absender, Antwortadresse,
  Nextclouds Vorlage mit maskiertem Text, Fehler ins Log und als `false` zurück. Neue E-Mail-Arten nutzen ihn ebenfalls.

## Mitgliederimport
CSV-Import (`MemberImportService`, Knopf „CSV importieren“ im Reiter „Mitglieder“, Recht „Mitglieder verwalten“). Die Oberfläche
liest die Datei und schickt sie als UTF-8 (Windows-1252 von Excel wird erkannt); der Server erkennt Trennzeichen und Spalten
über deutsche und englische Überschriften, darunter die des eigenen Exports, und prüft jede Zeile mit denselben Regeln wie
das Mitgliederformular. Zeilennummern entsprechen den Zeilen der Tabellenkalkulation. Doppelte werden gemeldet, nicht
angelegt: gleicher Vor- und Nachname gilt als dieselbe Person, außer beide Geburtsdaten sind bekannt und verschieden.
Gesucht wird nur im importierenden Verein und in der Datei - ob es die Person in einem anderen Verein gibt, verrät der Import
nicht (dafür gibt es die Suche mit der Zwei-Vereins-Prüfung). Eine Funktion außer „Mitglied“ wird nur mit „Rollen verwalten“
übernommen, eine Konto-Verknüpfung nie (sie steuert Rechte). Angelegt wird in Paketen zu höchstens 100 Zeilen (die
Oberfläche schickt 20), jede Zeile über `MemberService::create()` samt Protokoll.

## SEPA-Lastschrift
- Pro Verein und Bankkonto wird eine pain.008.001.02-Datei erzeugt, auf Wunsch (`format=pain.008.001.08`, Auswahl im SEPA-Tab, #90) eine pain.008.001.08-Datei: anderer Namespace und `BICFI` statt `BIC`, sonst gleicher Aufbau; es wird keine Anschrift mitgeschickt (bei Inlands- und SEPA-Lastschriften nicht nötig). Standard bleibt `.02`, bis Banken es nicht mehr annehmen (die Deutsche Kreditwirtschaft hat die Abkündigung vom November 2026 ausgesetzt).
- Eingezogen wird nur, wenn die Person eine IBAN **und** ein Mandat mit Unterschriftsdatum hat. Alle anderen werden in
  Vorschau und Export mit Grund gemeldet.
- Das unterschriebene Mandat liegt als normale Datei im Team-Ordner des Vereins in Nextcloud Files; in der
  Datenbank steht nur der Pfad.
- Sequenztyp immer `RCUR`, fehlende BIC wird als `NOTPROVIDED` (IBAN-only) gesendet, Entgeltregelung `SLEV`.
- Texte (Namen, Verwendungszweck) werden in den SEPA-Zeichensatz umgesetzt (`a-z A-Z 0-9 / - ? : ( ) . , ' + Leerzeichen`;
  Umlaute ausgeschrieben, `&` → `+`) und auf 70 bzw. 140 Zeichen gekürzt. IBAN, BIC und Gläubiger-ID ohne Leerzeichen, groß.
- Was die Bank ablehnen würde, kommt nicht in die Datei, sondern in die Liste „nicht enthalten“ mit Grund: Betrag ≤ 0,
  ungültige IBAN/BIC, Unterschriftsdatum ungültig oder in der Zukunft, Mandatsreferenz außerhalb des Zeichensatzes.
  Ein ungültiges Vereinskonto (IBAN, BIC, Gläubiger-ID) bricht den Export ab.
- Beträge und Kontrollsumme in Cent (keine Float-Summe), Nachrichten-ID je Datei eindeutig (Verein, Zeitstempel, Zufall),
  frühestes Einzugsdatum fünf TARGET2-Bankarbeitstage nach heute (lokales Datum). Optional wählt man im Reiter ein späteres
  Einzugsdatum (höchstens ein Jahr voraus, früher als möglich wird mit dem frühesten Datum abgelehnt, Wochenende/Feiertag
  → nächster TARGET2-Tag); Vorschau, Vorabankündigung und Datei nutzen dann dasselbe Datum.
- **Vorabankündigung (freiwillig)** (`SepaPrenotificationService`, `POST /sepa/notice`, Recht „SEPA-Export“): je Mitglied
  eine E-Mail mit genau den Buchungen, die der Export für dasselbe Konto und Datum enthielte - Betrag und Verwendungszweck je
  Buchung, Einzugsdatum, Gläubiger-ID, Mandatsreferenz, nur die letzten vier Stellen der IBAN. Der Export hängt nie davon ab:
  Vereine können ebenso mit der Beitragsrechnung, der Satzung oder auf Papier ankündigen. Die Oberfläche warnt (ohne zu
  sperren), wenn bis zum Einzug weniger als 14 Tage bleiben, und übernimmt nach dem Versand das angekündigte Datum für den
  Export; wer keine Adresse hat oder wessen E-Mail scheiterte, wird mit Namen genannt. Protokoll: Aktion `sepa_notice` mit
  Zahlen und Datum, ohne Namen.
- Nie vor Fälligkeit: Beiträge mit Fälligkeit bis zum frühesten Datum (oder ohne lesbare Fälligkeit) werden zu diesem
  eingezogen, Beiträge mit Fälligkeit bis 14 Kalendertage danach an ihrem Fälligkeitstag (nächster TARGET2-Tag), je Datum
  ein eigener `PmtInf`-Block; später fällige werden als „noch nicht fällig“ gemeldet und bleiben offen.
- **Einzugsläufe** (`verein_sepa_runs`): Beim Erstellen der Datei wechseln ihre Beiträge in einer Transaktion (Verein gesperrt)
  auf den Status „im Einzug“, und der Lauf wird mit Nachrichten-ID, Datum, Summe und Beitrags-IDs gespeichert. Ein zweiter Export
  enthält sie deshalb nicht noch einmal; hat sich zwischendurch ein Beitrag geändert, wird der Export abgelehnt. Danach markiert
  man den Lauf als bezahlt oder setzt ihn wieder auf unbezahlt (Recht „SEPA-Export“ und „Finanzen ändern“). Nur Beiträge, die noch
  im Einzug und in keinem neueren Lauf sind, werden geändert. Mahnungen lassen Beiträge im Einzug aus.
- Ist der Kontoinhaber verstorben, wird nicht eingezogen (das Mandat endet mit dem Tod).
- **Übergabe an die Vereinsbuchhaltung (#91):** Jeder Einzugslauf (`verein_sepa_runs.bookings`) merkt sich, woraus er besteht (Einzugsdatum, Beitragsart, Kategorie, Anzahl, Betrag; keine Namen). Ist die App Vereinsbuchhaltung (≥ 0.60.0) installiert, bietet die Liste der Einzüge „An die Vereinsbuchhaltung übergeben“: das Frontend (`BookkeepingHandover.vue`) liest deren Fähigkeit `vereinsbuchhaltung.proposals` und schickt je Teil einen Buchungsvorschlag an die OCS-Schnittstelle, mit der Sitzung des angemeldeten Kontos (kein gespeichertes Passwort, kein Aufruf vom Server aus). `externalRef` ist `verein:sepa:<msgId>:<Nr>`, also stabil: eine erneute Übergabe ersetzt die offenen Vorschläge. Das Konto je Beitragsart/Kategorie wählt man im Dialog (im Browser gemerkt). Gebucht wird dort nichts automatisch.
- `SepaServiceTest` prüft die Datei gegen das offizielle Schema (pain.008.001.02 und .08); die XSDs wird wegen der ISO-Lizenz nicht
  eingecheckt, sondern in der CI geladen (Commit und Prüfsumme fest, siehe `.github/workflows/tests.yml`).

## Online-Zahlung (Mollie)
Zahlungslinks per E-Mail, freiwillig je Verein; ohne API-Schlüssel ändert sich nichts.
- Jeder Verein hinterlegt seinen eigenen API-Schlüssel (`PUT /clubs/{clubId}/mollie`, Recht „Verein verwalten“ wie bei den
  Bankkonten). Es gibt keinen Schlüssel für die ganze Instanz und keinen Rückfall auf den eines anderen Vereins.
- Gespeichert wird nur, was Mollie annimmt: `MollieKeyService` fragt `GET /v2/profiles/me` und zeigt danach den Namen des
  Mollie-Profils und ob es ein Test- oder Live-Schlüssel ist. Ist Mollie nicht erreichbar, bleibt der alte Schlüssel.
- Er liegt verschlüsselt in Nextclouds `ICredentialsManager`, nicht in den Tabellen der App, und damit nicht in Sicherungen.
  Keine Antwort enthält ihn; das Protokoll nennt nur `test` oder `live`, das Nextcloud-Log nie.
- **Fehlersuche:** `MollieClient` schreibt jeden Aufruf ins Nextcloud-Log: Methode, Pfad, Status und Dauer, bei einer Ablehnung
  auch Mollies Begründung (`title`, `field`, `detail`), nie den Schlüssel oder ganze Inhalte. Erfolgreiche Aufrufe haben die
  Stufe „info“ (in Nextcloud normalerweise ausgeblendet), alles andere „warning“. Wie lange das Log aufbewahrt wird, legt die
  Nextcloud-Administration fest.
- Beim Löschen des Vereins und bei jeder Wiederherstellung wird er entfernt: Danach kann dieselbe Vereins-ID ein anderer
  Verein sein, dessen Zahlungen sonst auf dem falschen Konto landen würden.
- Solange Links aktiv sind, lässt sich der Schlüssel nicht entfernen und nur durch einen desselben Mollie-Profils (und
  derselben Art, Test oder Live) ersetzen: Mit einem anderen könnte die App die Zahlungen nicht mehr sehen. Aus demselben Grund lässt sich ein Verein
  mit aktiven Links nicht löschen.
  Ausweg, wenn sich die Links nicht zurückziehen lassen (Schlüssel nach einer Wiederherstellung verloren, anderes Konto
  gewünscht): `POST /clubs/{clubId}/mollie/discard-links` (`PaymentLinkService::discardActive()`, Recht „Verein verwalten“).
  Bezahlte Links werden zuerst verbucht, die übrigen mit dem Schlüssel bei Mollie archiviert, was dann noch aktiv ist,
  bekommt hier den Status `discarded`. Die Antwort nennt die Mollie-Nummern der Links, die dort noch bezahlbar sein
  können, denn eine Zahlung darüber wird nicht mehr verbucht.

**Zahlungslinks** (`PaymentLinkService`, Tabelle `verein_payment_links`, Recht „Beiträge bearbeiten“):
- Ein Link je offenem oder überfälligem Beitrag, einmal bezahlbar, eine E-Mail je zahlender Person (`FeePayer`). Nicht
  verschickt wird bei ausgetragenen, deaktivierten oder verstorbenen Mitgliedern und ohne E-Mail-Adresse; das wird mit Grund angezeigt.
  Schlägt die E-Mail fehl, wird ein neu angelegter Link wieder zurückgezogen.
- Mollie erhält Betrag, Vereinsname und Beitragsnummer, keine Namen, Adressen oder Beitragstexte.
- **Status:** `active` → `paid` (verbucht), `closed` (zurückgezogen, nichts bezahlt) oder `unexpected` (bezahlt, aber der Beitrag
  passte nicht mehr) → `resolved` (von Hand erledigt).
- **Abgleich statt Webhook:** `PaymentLinkJob` (alle 10 Minuten, höchstens 200 Links je Lauf, die am längsten nicht geprüften
  zuerst) fragt je aktivem Link die Zahlungen ab. Ist bezahlt und der Beitrag noch offen mit demselben Betrag, wird er „bezahlt“.
  Passt der Beitrag nicht mehr zum Link (storniert, gelöscht, von Hand bezahlt, anderer Betrag), wird der Link bei Mollie
  archiviert. So muss keine Stelle, die Beiträge ändert, an Links denken. Gibt Mollie zu einem Link keine brauchbare Antwort,
  endet der Lauf (meist ist Mollie dann nicht erreichbar), aber der Link kommt ans Ende der Reihe, damit er die anderen nicht dauerhaft aufhält.
- **Kein doppelter Einzug:** Ein Beitrag mit aktivem Link kommt nicht in die SEPA-Datei, sondern mit Grund in „nicht enthalten“.
  Link anlegen und SEPA-Export sperren beide den Verein (`lockForUpdate`). Zurückgezogen gilt ein Link erst, wenn er
  archiviert ist **und** keine Zahlung mehr läuft (`open`, `pending`, `authorized`): Eine schon geöffnete Zahlungsseite lässt
  sich trotz Archivieren noch bezahlen (im Testmodus geprüft). Auch `failed` gilt in der ersten Stunde als laufend, denn bei
  Mollie ist das nicht immer endgültig (im Testmodus wurde daraus noch `expired`).
- Fehlgeschlagene, abgebrochene und abgelaufene Zahlungsversuche ändern am Link nichts (er bleibt bezahlbar); der Zeitpunkt des
  letzten (`failed_at`) steht im Reiter „Finanzen“ neben dem Link. Mollie führt eine Zahlung nach einem
  Fehlschlag meist als `open` weiter (die Person kann es erneut versuchen) und meldet erst nach Ablauf (im Testmodus
  nach 15 Minuten) `expired`. Das ist nicht davon zu unterscheiden, dass jemand den Link nur geöffnet hat; deshalb steht dort
  „nicht abgeschlossen“ statt „fehlgeschlagen“. Weil Mollie den Fehlschlag nicht deutlich anzeigt, sagt die E-Mail, dass man es
  mit demselben Link erneut versuchen kann.
- Geld für einen nicht mehr passenden Beitrag wird nie still verbucht, sondern im Reiter „Finanzen“ gemeldet.
- Rückerstattungen und Rückbuchungen erkennt die App nicht; der Beitrag wird dann von Hand wieder geöffnet.

**Selbst bezahlen** („Meine Daten“, `MemberPaymentService`, `/me/payments`): Hat der Verein einen API-Schlüssel, zahlt ein Mitglied
dort seine eigenen offenen Beiträge, mit demselben Link wie in der E-Mail. Stammdaten und Bankverbindung bleiben schreibgeschützt.
- **Mitgliedschaft verlängern:** Ist nichts offen, legt der Knopf den Beitrag des laufenden Zeitraums an, falls es ihn noch nicht
  gibt, sonst vorzeitig den des nächsten (`FeeRunService::renewal()`). Vor einer vorzeitigen Verlängerung erscheint eine Warnung.
  Es gelten die Regeln des Beitragslaufs (Kategorie, Altersstaffel, Ehrenmitglieder, Austritt), höchstens ein Zeitraum im Voraus. Von Hand angelegte
  Beiträge haben keinen `period`; sie zählen hier für den Zeitraum ihrer Fälligkeit, damit niemand dasselbe Jahr zweimal zahlt. Weil der
  Beitrag denselben `period` trägt und unter derselben Sperre entsteht, berechnet ihn der Beitragslauf nicht noch einmal. Der Server
  rechnet neu und lehnt ab, wenn Zeitraum oder Betrag nicht mehr dem entsprechen, was das Mitglied gesehen hat.
- Nicht angeboten wird das Verlängern, wenn jemand anderes die Beiträge zahlt oder das Mitglied erst im laufenden Zeitraum
  eingetreten ist und noch keinen Beitrag dafür hat (ob anteilig berechnet wird, entscheidet der Beitragslauf). Zusatzbeiträge von Gruppen kommen weiter mit dem Beitragslauf.
- Ein selbst angelegter Beitrag bleibt offen, wenn die Zahlung abgebrochen wird. Ein selbst gestarteter Link läuft nach einem Tag
  ab (`expires_at`), damit der Beitrag wieder in den SEPA-Export kommt. Verschickt der Verein den Link per E-Mail, entfällt der Ablauf.
- **Spenden** (`DonationService`, Tabelle `verein_donations`): nur, wenn der Verein es im Reiter „Verein“ einschaltet
  (`donations_enabled`) und nur für aktive Mitglieder. Eine Spende ist kein Beitrag: Sie steht in einer eigenen Liste (Reiter „Finanzen“ und „Meine Daten“) und kommt weder
  in die Beitragsstatistik noch in Mahnlauf oder SEPA-Export. Sie läuft als einmalige Zahlung (`POST /v2/payments`), die von selbst
  verfällt; nicht abgeschlossene Versuche werden gelöscht. Mollie erfährt keinen Namen. Spendenbescheinigungen erstellt die App nicht.
- Solange eine Spende noch bezahlt werden kann, lassen sich API-Schlüssel und Verein nicht entfernen. Ausweg, wenn der Schlüssel
  fehlt oder bei Mollie widerrufen wurde: „Zahlungslinks verwerfen“ (siehe oben) verwirft auch solche Spenden
  (`DonationService::discardOpen()`) und nennt ihre Mollie-Nummern. Bezahlte werden vorher verbucht; bei einem gültigen Schlüssel
  oder einer Störung bei Mollie bleibt die Spende stehen, denn dann klärt sie sich von selbst.
- Datenschutz: Mollie verarbeitet die Zahlungsdaten der Mitglieder; der Verein nennt das in seiner Datenschutzerklärung. Mollie
  berechnet Gebühren je Zahlung.

## Sicherung
Täglich läuft ein Nextcloud-Hintergrundjob (`DailyBackupJob`), der alle Vereinstabellen als komprimierte JSON-Datei im
App-Datenordner ablegt (`BackupService`). Alte Sicherungen werden nach 30 Tagen gelöscht, die neuesten 7 bleiben immer erhalten,
höchstens 100 werden aufbewahrt. Nextcloud-Administratoren sehen die Liste im Reiter „Verein“, können sofort sichern und
herunterladen. Die Sicherung braucht keine Datenbank-Werkzeuge und läuft auf jeder von Nextcloud unterstützten Datenbank.
Hochgeladene Sicherungen dürfen 100 MB groß sein (Fotos lassen sich kaum komprimieren), höchstens aber so groß, wie PHP es zulässt
(`upload_max_filesize`); größere spielt `occ` ein.
Zurückspielen: `occ verein:backup:list` und `occ verein:backup:restore <Name oder Pfad>` oder im Reiter „Verein“ (`BackupController`,
siehe `BackupAccess`). Wer kein Nextcloud-Administrator ist, stellt Rollen, Rollenzuweisungen und das Änderungsprotokoll nicht mit
wieder her (`BackupService::ADMIN_ONLY_TABLES`); sonst ließen sich damit Rechte vergeben oder Spuren löschen. Weil eine Sicherung
auch Konto-Verknüpfungen, Funktionen und die Zuordnung Funktion → Rolle enthält, braucht ein Nicht-Admin zusätzlich „Rollen verwalten“. Vorher wird automatisch eine Sicherung des aktuellen Stands angelegt, das Ersetzen läuft in einer Transaktion.
Kalender und Adressbuch brauchen keine Sicherung: Sie werden aus den Mitgliederdaten erzeugt.
Das Zurückspielen wird in der CI mit SQLite, MySQL, MariaDB und PostgreSQL geprüft (für PostgreSQL werden die ID-Zähler nachgezogen).

## Kalender
Pro Verein ein Kalender „Vereinstermine <Verein>“ (der Name folgt der Sprache des Nutzers, englisch „Club events …“) mit jährlich wiederkehrenden Geburtstagen und Vereinsjubiläen (Eintrittstag)
aktiver Mitglieder - nicht für Ausgetretene, Verstorbene, Deaktivierte oder Anonymisierte.

Seit 0.18 ist er ein **App-Kalender** über Nextclouds öffentliche Schnittstelle `OCP\Calendar\ICalendarProvider`
(`lib/Calendar/ClubCalendarProvider.php`, angemeldet in `Application::register()`): Nextcloud fragt die App bei jedem Abruf,
welche Kalender ein Nutzer hat, und die App liefert die Termine live aus den Mitgliederdaten. Es werden keine Termine
gespeichert, nichts muss synchron gehalten oder gelöscht werden, und die App braucht keine internen Klassen der
Kalender-App mehr. Sichtbar ist er für Mitglieder der im Verein eingetragenen Nextcloud-Gruppen (Reiter „Verein“,
„Kalendergruppen“) - die App prüft die Gruppenzugehörigkeit selbst; Nextcloud zeigt ihn nur lesend, in der Kalender-App und
per CalDAV (Handys). `ClubEvent` passt die Termine daran an, wie Nextclouds Einbindung (`AppCalendar`) sie liest.

Bis 0.17 lagen die Termine als Kopie in einem echten Kalender eines Admin-Kontos, der mit den Gruppen geteilt wurde; dafür
brauchte die App interne Klassen (`CalDavBackend`, Sharing), und beim Löschen von Personen blieben gelegentlich Termine
zurück. Der Reparaturschritt `RemoveLegacyCalendars` (in `info.xml` unter `repair-steps`) löscht diese alten Kalender beim
Update einmalig samt Terminen und Freigaben; schlägt das fehl, bleibt der alte Kalender stehen und kann in der Kalender-App
gelöscht werden. Die Spalte `verein_clubs.calendar_uri` bleibt nur, damit ältere Sicherungen einspielbar bleiben.

## Adressbuch
Pro Verein ein Adressbuch „Mitglieder <Verein>“ (Name in der Sprache des Nutzers, englisch „Members …“) mit den aktiven
Mitgliedern - dieselbe Regel wie beim Kalender, also keine Ausgetretenen, Verstorbenen, Deaktivierten oder Anonymisierten
(Wunsch aus Issue #28: Trainer und Vorstand finden Telefon und E-Mail schnell, Verteiler in Thunderbird).

Gebaut wie der Kalender: **nichts wird gespeichert oder synchronisiert.** `lib/Contacts/ClubCards.php` erzeugt die vCards
(Version 3.0) bei jedem Abruf aus den Mitgliederdaten; `ClubAddressBookProvider`, `ClubAddressBook` und `ClubCard` reichen sie
nur an Nextcloud weiter. Gepflegt wird ausschließlich in der Vereinsverwaltung - das Adressbuch ist schreibgeschützt
(Anlegen, Ändern, Löschen über CardDAV = 403), sonst gäbe es zwei Stellen für dieselben Daten und Konflikte etwa bei der
E-Mail-Adresse für Vorabankündigungen.

- **Wer es sieht:** Mitglieder der im Verein eingetragenen Nextcloud-Gruppen (Reiter „Verein“, „Nextcloud-Gruppen für das
  Mitglieder-Adressbuch“, Spalte `verein_clubs.address_book_groups`). Leer = niemand; das ist der Ausgangszustand nach dem
  Update. Die App prüft die Gruppenzugehörigkeit selbst und nur für aktivierte Konten. Nie öffentlich.
- **Was drin steht:** Name, E-Mail, Telefon und der Verein (ORG). Adresse und Geburtsdatum nur, wenn der Verein sie
  einschaltet (`verein_clubs.address_book_fields`, JSON-Liste aus `Club::ADDRESS_BOOK_OPTIONAL_FIELDS`; andere Felder wie die
  IBAN sind gar nicht vorgesehen). Kategorien: Funktion (nur Vorstand/Kassierer, nicht „Mitglied“), Amt und die Gruppen im
  Verein, in denen die Person gerade ist. Die Kontakte-App zeigt Kategorien als Gruppen.
- **Fotos (#69):** `verein_member_photos`, ein Foto je Mitgliedschaft (jeder Verein pflegt sein eigenes, nie vereinsübergreifend).
  `MemberPhotoService` prüft den Upload (JPEG/PNG, 5 MB, 40 Megapixel) und kodiert mit GD neu: höchstens 512 px plus 64-px-Quadrat
  für die Liste, ohne EXIF; das Original wird nicht gespeichert. Gespeichert in der Datenbank (base64), damit Sicherung,
  Wiederherstellung, Anonymisieren und Entfernen sie wie andere Mitgliedsdaten behandeln. Sehen = `verein.member.view`,
  ändern = `verein.member.manage`, beides über `MemberScope`. Auf der Karte als eingebettetes `PHOTO` nur mit dem optionalen
  Feld `photo` des Vereins **und** der Freigabe am Mitglied (`in_address_book`, Standard aus). Beim Auflisten werden keine
  Bilder geladen: der ETag einer Karte mit Foto ist ein Hash aus Karte ohne Foto und Foto-Hash, das Bild selbst lädt erst
  `ClubCard::get()` (Closure aus `ClubCards::build()`).
- **Nicht mitgeschickt = unverändert:** `ClubService` ändert die beiden Einstellungen nur, wenn sie im Aufruf vorkommen, damit
  eine ältere Oberfläche oder ein Skript die Sichtbarkeit nie versehentlich erweitert oder löscht.
- **Synchronisation:** Die Karten enthalten keine Zeitstempel; ihr ETag ist ein Hash des Inhalts und ändert sich genau dann,
  wenn sich die Karte ändert. Das Adressbuch meldet ein `getctag` über alle ETags, danach richten sich Clients ohne Sync-Token.
- **Schnittstelle:** Anders als beim Kalender gibt es dafür keine öffentliche `OCP`-Schnittstelle (`OCP\Contacts\IManager`
  erreicht nur die Suche, nicht CardDAV). Genutzt wird die Integrationsschnittstelle der DAV-App
  `OCA\DAV\CardDAV\Integration\IAddressBookProvider` (seit Nextcloud 19, auch von Nextclouds App „Contacts Interaction“
  benutzt), angemeldet in `appinfo/info.xml` unter `<sabre><address-book-plugins>`; dafür muss die App dort auch den Typ `<types><dav/></types>` haben, sonst übergeht Nextclouds `PluginManager` den Eintrag stillschweigend (`AppInfoTest` prüft beides). Die Ausnahme von Regel 14 ist bewusst:
  Jede Methode des Providers fängt alle Fehler ab und schreibt sie ins Log, damit ein Problem nie die übrigen Adressbücher
  eines Nutzers lahmlegt. Weil die DAV-Klassen in den Unit-Tests fehlen, steckt die Logik in `ClubCards` (Unit-Test
  `ClubCardsTest`); die Anbindung prüft die CI gegen echte Nextcloud-Installationen 33 bis 35 (`smoke.php addressbook` und
  CardDAV-Abrufe mit `curl`).

## Technik
- Backend: PHP, Nextcloud AppFramework (Controller → Service → Mapper/Entity), Migrationen in `lib/Migration`.
- Frontend: Vue 3 + `@nextcloud/vue`, gebaut mit Vite nach `js/dist/`: ein kleiner Einstieg `nextcloud-verein.mjs`, der Rest in
  `js/dist/chunks/` - selten Gebrauchtes (Statistik-Diagramme, Nextclouds Dateiauswahl, Datums-Sprachdateien) lädt der Browser
  erst bei Bedarf. Beim Kopieren auf einen Server immer den ganzen Ordner `js/dist/` mitnehmen. Der ausgewählte Verein liegt in
  `js/store/club.js`; `js/api.js` hängt die `clubId` an jede Anfrage. Die Adresse der Nextcloud (Unterordner, `index.php`)
  gibt die Seite dem Frontend über `data-url-root` mit (`js/absoluteUrl.js`).
- Oberfläche (in 0.19.3 jede Seite bei 390 bis 1600 Pixel Breite durchgeklickt): Listen zeigen „Bearbeiten“ und ein Menü
  „…“ (`NcActions` mit `force-menu`, sonst wird eine einzelne Aktion als leerer Symbolknopf gezeigt). Jede Tabelle steckt in
  `.table-scroll` und scrollt seitlich statt die Seite zu verbreitern; Nextclouds Kern-CSS verbietet Umbrüche in Tabellen, die
  App erlaubt sie in `App.vue` wieder. Lange Listen (`.sticky-actions`) bleiben einzeilig, ihre Aktionsspalte steht fest; die
  Zeilenfarbe kommt als `--row-tint`. `NcTextField` zeigt bei `null` gar nichts an: Formulare füllen leere Felder mit `''`.
  Keine Klassennamen, die Nextcloud selbst belegt (`warning`, `error`, `success`, `loading`, `icon-*`).
- Tests: PHPUnit (`tests/Unit`), Nextcloud-Klassen kommen aus den `nextcloud/ocp`-Stubs.
- PDF-Export: TCPDF aus `vendor/` (im Release-Archiv enthalten, aus dem Quellcode `composer install --no-dev`); fehlt es,
  antwortet der Export mit 503 und einem Hinweis. Hat eine andere App schon eine `TCPDF`-Klasse geladen, wird diese
  benutzt statt die eigene ein zweites Mal zu deklarieren (sonst PHP-Fatal-Error).
  TCPDF 7 ist eine Schicht über den Paketen `tc-lib-*`: `Service/Export/TcpdfLoader` meldet nur deren Klassen an, nicht
  Composers ganzen Autoloader (der in einer Entwicklungsumgebung auch `OCP\` auf die Test-Stubs zeigen lässt), und setzt
  die eigene Schrift als Standard. `PdfExporterTest` prüft, was auf den Seiten steht, nicht nur, dass ein PDF entsteht.
- Release-Archiv: `scripts/build-archive.sh` (von `release.yml` und dem CI-Job `archive` benutzt) - gebautes Frontend,
  Produktions-Abhängigkeiten, TCPDF und `tc-lib-*` ohne Beispiele und Werkzeuge, die Schriften aus `fonts/`, keine Dev-Dateien.
  Der CI-Job entpackt genau dieses Archiv in ein separates `custom_apps/` einer frischen Nextcloud, aktiviert es und lässt
  Smoke-Test und Hintergrundjobs über Webcron laufen.
- App Store: Nach dem GitHub-Release signiert der Job `appstore` in `release.yml` das veröffentlichte Archiv und meldet es dem
  Store (`scripts/appstore-upload.sh`, auch von Hand nutzbar); Vorabversionen (`-beta`) bleiben außen vor. Schlüssel und Token
  liegen in der GitHub-Umgebung `appstore`, die nur Läufe für `v*`-Tags nutzen dürfen. Scheitert der Store, bleibt das
  GitHub-Release bestehen; „Re-run failed jobs“ versucht es erneut.
- Übersetzungen: englische Quelltexte, Deutsch, Niederländisch und Französisch in `l10n/de.json`, `nl.json`, `fr.json` (einzige von Hand gepflegte Dateien, `php scripts/l10n.php build`
  erzeugt den Rest; `L10nTest` meldet Fehlendes). Oberfläche und Meldungen kommen in der Sprache des Nutzers; PHP-Klassen
  bekommen `IL10N` als optionales letztes Argument (sonst englisch über `L10n\SourceL10n`). `occ` bleibt englisch.
  Dokumente (PDF, Mahnschreiben, SEPA-Verwendungszweck, der gespeicherte Standardtext eines Beitrags) kommen in der
  Sprache der Instanz, wenn in der config.php `default_language` oder `force_language` gesetzt ist, sonst in der Sprache
  dessen, der sie erstellt (`L10n\DocumentL10n`) - so sehen die Briefe gleich aus, egal wer sie druckt.
- Englisch ist die Quelle aller Übersetzungen: ein Begriff je Fachbegriff nach `docs/GLOSSARY.md` (Verein = club, Funktion =
  position, Beitragskategorie = fee category, Mahnwesen = payment reminders, …). `L10nTest` liest die verbotenen Wörter aus
  dem Glossar und prüft Stilregeln (… statt ..., typografische Anführungszeichen, keine fest formatierten Beträge/Daten).
- Datum und Beträge stehen nie formatiert im Text, sondern werden nach der Spracheinstellung formatiert: im Browser
  `js/format.js` (Nextclouds Gebietsschema des Kontos), in PHP `L10n\Formats` (mit der Erweiterung intl nach ICU, sonst
  deutsch bzw. englisch). Gespeicherte Werte bleiben intern (Anrede `Herr`/`Frau`/`Divers`/`Firma`, Funktion
  `member`/`treasurer`/`admin`); Oberfläche und CSV-Export zeigen die Bezeichnung, der Import nimmt beides an.
- PDFs nutzen DejaVu Sans (aus `fonts/`, als Teilmenge eingebettet), damit auch Namen wie „Łukasz“ oder kyrillische korrekt erscheinen;
  Tabellenzellen stauchen zu lange Texte, statt überzulaufen.
- API-Übersicht: `docs/API.md` wird aus den Routen erzeugt (`php scripts/ApiDocs.php`), ein Test hält sie aktuell.

## Fehlerbehandlung
Dienste werfen `ValidationException` (400), `NotFoundException` (404), `PermissionDeniedException` (403) oder
`DependencyMissingException` (503); deren Texte sind für Nutzer gedacht. Controller geben jede Ausnahme an
`RespondsWithErrors::errorResponse()` weiter. Alles Unerwartete wird als 500 mit allgemeinem Text beantwortet, die
Einzelheiten stehen nur im Nextcloud-Log (Datenbankfehler können SQL enthalten). Ein Test stellt sicher, dass kein
Controller einen Ausnahmetext selbst in eine Antwort schreibt.

## Entwicklung
```
composer update
vendor/bin/phpunit
npm ci && npm run build
```
Bei jeder Änderung, die Rechte betrifft, bitte mit einem echten Nicht-Admin-Konto testen. Beim Ausspielen
auf eine Nextcloud immer aus einem frischen Verzeichnis kopieren und danach die Dateien per Prüfsumme mit dem Repo
vergleichen. Für jede Veröffentlichung `<version>` in `appinfo/info.xml` erhöhen.

## Datenschutz im Repo
Das Repository ist öffentlich. Keine echten Mitgliederdaten, Domains, Servernamen, E-Mail-Adressen oder Firmenbezüge in Code, Tests, Doku oder Commit-Texten (Beispiele: `Mustermann`, `cloud.example.org`). Commits laufen unter der GitHub-noreply-Adresse.

## Sicherheit
- Rechte je Endpunkt (`#[RequirePermission]`), Mandantentrennung über `clubId` (jede ID-Abfrage prüft die Vereinszugehörigkeit).
- Schreibende Endpunkte behalten den CSRF-Schutz von Nextcloud; nur lesende Endpunkte und Downloads dürfen `@NoCSRFRequired` tragen (Test).
- SQL nur über Query-Builder mit Parametern, SEPA-XML mit Escaping, CSV-Export gegen Formelinjektion geschützt.
- Personen sind vereinsübergreifend geteilt. Seit 1.23.0 ändert IBAN/BIC, E-Mail und „verstorben“ nur, wer die Person in allen ihren Vereinen verwalten darf, und ein Konto verknüpft nur, wer überall Rollen verwalten darf (siehe „Rechte“). Name und Anschrift bleiben für jeden Verein der Person änderbar.
- Kontosuche: Der Rollen-Reiter sucht Konten über Nextclouds Teilen-Suche und hält sich damit an deren Einschränkungen (nur eigene Gruppen, keine Aufzählung). Die Kontosuche im Mitgliederformular nennt die verknüpfte Person nur, wenn sie im eigenen Verein ist.
- Mahnungen und Mitgliedsbestätigungen per E-Mail sind je Konto begrenzt (20 bzw. 60 Aufrufe pro Stunde, `#[UserRateLimit]`).
- CSV-Felder mit Zeilenumbruch (auch `\r`), Semikolon oder Anführungszeichen werden in Anführungszeichen gesetzt.
