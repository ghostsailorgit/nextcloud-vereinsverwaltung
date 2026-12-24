# Glossary: English terms of the app

The English texts are the source of every translation (`t('verein', '…')`, `$l->t()`), so they have to be right first.
This list fixes one English term per concept. German, Dutch and French are shipped (`l10n/de.json`, `nl.json`, `fr.json`);
the Dutch and French terms are listed under "Dutch and French" below.

**Checked by a test:** every word in `backticks` in the "Not" column must not appear in any source string
(`L10nTest::testSourceStringsFollowTheGlossary`, whole words, case-insensitive). Add a row here and the test enforces it.

## Style

- **US English** (Nextcloud's convention): recognize, organization, totaling, canceled, anonymize.
- **Sentence case** for buttons, labels, headings and tabs: "Add member", "Fee categories".
- Nextcloud's own words: **account** (not "user", "login"), **Email**, **team folder**, **Files**, **Calendar app**,
  **administrator**.
- Buttons name the action: "Delete fee", "Create 3 letters" – not "OK".
- Quotation marks in texts are typographic: “Club” tab (German „Verein“). Straight `"` break HTML attributes.
- Ellipsis is the single character **…** ("Loading…"), never "...".
- No abbreviations in the UI ("Memb. ID", "yrs.").
- Dates and amounts never appear formatted in a text: they are placeholders, formatted in the reader's locale –
  `js/format.js` in the browser, `L10n\Formats` in PHP (letters and PDFs in the document language). "DD.MM.YYYY" only
  where it describes what the CSV import accepts.

## Terms

| Concept (German) | English | Not |
|---|---|---|
| Verein | **club** | `association` |
| Vereinsverwaltung (app name) | **Club Management**; menu entry **Clubs** | |
| Mitglied / Person / Mitgliedschaft | **member** / **person** / **membership** | |
| Eintritt / Austritt | **joined**, **date joined** / **left**, **date left** | `join date`, `leave date` |
| Gründungsmitglied / Ehrenmitglied / verstorben | **founding member** / **honorary member** / **deceased** | |
| deaktivieren | **deactivate** (a member) | |
| Vereinsfunktion (Mitglied, Kassierer, Vorstand) | **position**: Member, Treasurer, Board | `club role` |
| Vorstand / Kassierer | **board** / **treasurer** | `committee`, `cashier` |
| Rolle (Rechte-Paket) | **role** | |
| Recht / Berechtigung | **permission** | `rights` |
| automatische Rechte | **automatic permissions** | |
| Nextcloud-Konto | **Nextcloud account**, **linked** account | `user`, `NC account` |
| Anrede | **title** | `salutation` |
| Herr / Frau / Divers / Firma | **Mr** / **Ms** / **Mx** / **Company** | `Diverse` |
| Geburtsdatum | **date of birth** | `birth date` |
| Postleitzahl | **postal code** | |
| E-Mail | **Email** | `e-mail` |
| Telefon | **phone** | `telephone` |
| Beitrag | **fee** (in letters: **membership fee**) | `dues` |
| Beitragskategorie | **fee category** | `fee rate` |
| beitragsfrei | **fee-exempt** | `fee-free` |
| Beitragslauf | **annual fee run** | |
| anteilig | **pro rata** | |
| fällig / Fälligkeit | **due** / **due date** | |
| Status offen / bezahlt / überfällig / storniert | **unpaid** / **paid** / **overdue** / **canceled** | `cancelled` |
| Mahnwesen | **payment reminders** | `dunning`, `dunned` |
| Mahnstufen 1 / 2 / 3 | **payment reminder** / **second reminder** / **final notice** | |
| Mahnschreiben / Mahnlauf | **reminder letter** / **reminder run** | |
| SEPA-Lastschrift / Einzug | **SEPA direct debit** / **collection**, **collect** | |
| Einzugsdatum | **collection date** | |
| Lastschriftmandat / Mandatsreferenz | **direct debit mandate** (**mandate**) / **mandate reference** | |
| Unterschriftsdatum (Mandat) | **date of signature** | `mandate date`, `signature date` |
| Vorabankündigung (Pre-Notification) | **advance notice** (of the direct debit) | `pre-notification`, `prenotification` |
| Gläubiger-ID | **creditor identifier** (short: **creditor ID**) | |
| Verwendungszweck | **payment reference** | `remittance information` |
| Bankkonto / Bankverbindung / Kontoinhaber | **bank account** / **bank details** / **account holder** | |
| Finanzen (Reiter) | **Finances** | `Finance` |
| Änderungsprotokoll (Reiter „Protokoll“) | **audit log** | `change log` |
| Datenauskunft (Art. 15 DSGVO) | **personal data export** | `data information` |
| Meine Daten | **My data** | `self-disclosure` |
| anonymisieren | **anonymize** | `anonymise` |
| Sicherung / wiederherstellen | **backup** / **restore** | |
| Team-Ordner | **team folder** | |
| Vereinstermine (Kalender) / Jubiläum | **Club events** / **membership anniversary** | |

## Spelling

British spellings that are not used: `recognise`, `recognised`, `totalling`, `organisation`, `colour`, `licence`
(checked like the "Not" column).

## Dutch and French

Dutch uses informal **je**, French **vous**; both follow Belgian usage where it differs. Words a person must type into an
import file (Yes/No, positions) stay English in quotes, because the import only reads English and German.

| English | Dutch | French |
|---|---|---|
| club | vereniging | association |
| member / membership | lid / lidmaatschap | membre / affiliation |
| date joined / date left | datum van toetreding / datum van uittreding | date d’adhésion / date de départ |
| position: Member, Treasurer, Board | functie: Lid, Penningmeester, Bestuur | fonction : Membre, Trésorier, Conseil d’administration |
| office | ambt | poste |
| permission | recht | autorisation |
| title: Mr / Ms / Mx / Company | aanspreking: De heer / Mevrouw / Mx / Bedrijf | civilité : Monsieur / Madame / Mx / Société |
| fee / fee category / fee-exempt | lidgeld / lidgeldcategorie / vrijgesteld van lidgeld | cotisation / catégorie de cotisation / exonéré de cotisation |
| annual fee run | lidgeldronde | appel de cotisations |
| unpaid / paid / overdue / canceled | openstaand / betaald / achterstallig / geannuleerd | impayée / payée / en retard / annulée |
| payment reminder / second reminder / final notice | betalingsherinnering / tweede herinnering / laatste aanmaning | rappel de paiement / deuxième rappel / mise en demeure |
| SEPA direct debit / collection | SEPA-domiciliëring / inning | domiciliation SEPA / encaissement |
| mandate / date of signature | mandaat / datum van ondertekening | mandat / date de signature |
| advance notice | voorafgaande kennisgeving | notification préalable |
| creditor ID | schuldeiser-ID | ID créancier |
| payment reference | mededeling | communication |
| payment link / withdraw | betaallink / intrekken | lien de paiement / retirer |
| audit log | logboek | journal des modifications |
| backup / restore | back-up / terugzetten | sauvegarde / restaurer |
| team folder | teammap | dossier d’équipe |
