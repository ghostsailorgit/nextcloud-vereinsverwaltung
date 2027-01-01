<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Integration smoke test inside a real Nextcloud (used by the CI on several Nextcloud versions and databases).
 * Runs the app's services against the real database, calendar and app data - things the unit tests mock.
 *
 *   php smoke.php run     creates clubs, members (incl. CSV import), fee run, dunning + letters, audit log paging,
 *                         a role for the non-admin CI user, anonymize, and a backup; writes smoke-state.json
 *   php smoke.php mutate  deletes a member (to see the restore bring it back)
 *   php smoke.php calendar the club app calendar for a group member (not for others) and the one-time removal of
 *                         an old stored calendar by the repair step RemoveLegacyCalendars
 *   php smoke.php addressbook the club address book (app address book of the DAV app) for a group member, not for others
 *   php smoke.php verify after `occ verein:backup:restore <backup> --yes`: counts must equal the backup's
 *
 * Exits non-zero on the first failed check, an uncaught exception or an early end (bootstrap.php): end a mode with finish(0).
 * Only made-up data ("CI ..."), in a throw-away CI instance.
 */

declare(strict_types=1);

use OCA\Verein\Db\AuditLogMapper;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Service\BackupService;
use OCA\Verein\Service\ClubService;
use OCA\Verein\Service\DunningService;
use OCA\Verein\Service\Export\PdfExporter;
use OCA\Verein\Service\FeeRateService;
use OCA\Verein\Service\FeeRunService;
use OCA\Verein\Service\FeeService;
use OCA\Verein\Service\MemberImportService;
use OCA\Verein\Service\MemberService;
use OCA\Verein\Service\RBAC\RoleService;
use OCP\Server;

require __DIR__ . '/bootstrap.php';

$stateFile = __DIR__ . '/smoke-state.json';
$mode = $argv[1] ?? 'run';

function check(bool $ok, string $what): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: $what\n");
        finish(1);
    }
    echo "ok   $what\n";
}

/** @template T @param class-string<T> $c @return T */
function svc(string $c) {
    return Server::get($c);
}

if ($mode === 'run') {
    $clubs = svc(ClubService::class);
    $club = $clubs->create(['name' => 'CI Verein', 'street' => 'Vereinsweg 1', 'postalCode' => '12345', 'city' => 'Musterstadt']);
    $other = $clubs->create(['name' => 'CI Anderer Verein']);
    $clubId = $club->getId();
    check($clubId > 0 && $other->getId() !== $clubId, 'two clubs created');
    $clubs->createAccount($clubId, ['label' => 'Konto', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX', 'creditorId' => 'DE98ZZZ09999999999', 'isDefault' => true]);

    $rates = svc(FeeRateService::class);
    $adult = $rates->create($clubId, ['name' => 'Erwachsene', 'amount' => 24, 'isDefault' => true]);
    $rates->create($clubId, ['name' => 'Jugend', 'amount' => 12, 'isDefault' => false]);
    $rates->create($clubId, ['name' => 'Ehrenmitglied', 'amount' => 0, 'isDefault' => false]);
    check(count($rates->findByClub($clubId)) === 3, 'three fee categories incl. a fee-free one (amount 0 must insert)');
    $monthly = $rates->create($clubId, ['name' => 'CI Monat', 'amount' => 5, 'billingInterval' => 'monthly']);
    check(array_values(array_filter($rates->findByClub($clubId), fn ($r) => $r->getId() === $monthly->getId()))[0]->getBillingInterval() === 'monthly', 'payment interval stored');
    $rates->delete($clubId, $monthly->getId());
    $tiered = $rates->create($clubId, ['name' => 'CI Staffel', 'ageTiers' => [['fromAge' => 0, 'amount' => 0], ['fromAge' => 18, 'amount' => 25.5]], 'ageCutoff' => '06-30']);
    $stored = array_values(array_filter($rates->findByClub($clubId), fn ($r) => $r->getId() === $tiered->getId()))[0];
    check($stored->getAgeCutoff() === '06-30' && $stored->getAgeTierList()[1]['amount'] == 25.5, 'age tiers and cut-off day stored');
    $rates->delete($clubId, $tiered->getId());

    // CSV import: UTF-8 umlauts, German dates, IBAN with blanks, a bad IBAN and a duplicate line
    $csv = "Anrede;Vorname;Nachname;Straße;PLZ;Ort;IBAN;Geburtsdatum;Eintritt;Beitragskategorie\n"
        . "Frau;Jördis;CI Müller;Musterweg 1;12345;Musterstadt;DE89 3704 0044 0532 0130 00;01.02.1980;01.03.2015;\n"
        . "Herr;Kai;CI Jung;Musterweg 2;12345;Musterstadt;;02.03.2008;01.10.2025;Jugend\n"
        . "Herr;Ehren;CI Mitglied;Musterweg 3;12345;Musterstadt;;03.04.1950;01.01.2000;Ehrenmitglied\n"
        . "Herr;Falsch;CI Iban;;;;DE00 1234;;;\n"
        . "Frau;Jördis;CI Müller;;;;;;;\n";
    $import = svc(MemberImportService::class);
    $plan = $import->plan($clubId, $csv, true);
    check($plan['counts'] === ['ok' => 3, 'error' => 1, 'duplicate' => 1], 'import preview: 3 ok, 1 error, 1 duplicate (got ' . json_encode($plan['counts']) . ')');
    $result = $import->import($clubId, $csv, true, [2, 3, 4, 5, 6]);
    check(count($result['created']) === 3 && count($result['skipped']) === 2, 'import created 3, skipped 2');

    $members = svc(MemberService::class);
    $late = $members->create($clubId, ['name' => 'CI Spät', 'firstName' => 'Lea', 'phone' => '+49 170 1234567', 'joinDate' => '2025-10-15', 'birthDate' => '1990-05-05', 'street' => 'Musterweg 4', 'postalCode' => '12345', 'city' => 'Musterstadt']);
    $paused = $members->create($clubId, ['name' => 'CI Pause', 'firstName' => 'Paul', 'joinDate' => '2010-01-01']);
    $members->deactivate($clubId, $paused->getId());
    $former = $members->create($clubId, ['name' => 'CI Ehemalig', 'firstName' => 'Ella', 'joinDate' => '2000-01-01', 'leaveDate' => '2020-12-31', 'email' => 'ella@example.org']);
    $all = $members->findAll($clubId);
    check(count($all) === 6, 'six members in the club (got ' . count($all) . ')');
    $byName = [];
    foreach ($all as $m) {
        $byName[$m->getName()] = $m;
    }
    check($byName['CI Müller']->getFirstName() === 'Jördis' && $byName['CI Müller']->getIban() === 'DE89370400440532013000', 'umlauts and normalised IBAN stored');
    check($byName['CI Spät']->getPhone() === '+49 170 1234567', 'phone number stored (migration + entity)');
    check($byName['CI Müller']->getBirthDate() !== null && str_starts_with((string)$byName['CI Müller']->getBirthDate(), '1980-02-01'), 'German date stored as ISO');

    $groups = svc(\OCA\Verein\Service\ClubGroupService::class);
    $group = $groups->create($clubId, ['name' => 'CI Gruppe', 'description' => 'Montags']);
    $period = $groups->addMember($clubId, $group->getId(), $late->getId(), '2025-11-01');
    $groups->updatePeriod($clubId, $period->getId(), '2025-11-01', '2025-12-31');
    $groups->addMember($clubId, $group->getId(), $late->getId(), '2026-02-01');
    $rows = $groups->periodsOfGroup($clubId, $group->getId());
    check(count($rows) === 2 && $rows[0]['joinedOn'] === '2026-02-01' && $rows[1]['leftOn'] === '2025-12-31' && $groups->list($clubId)[0]['currentMembers'] === 1, 'group with a member who left and joined again');
    $groups->delete($clubId, $group->getId());
    check($groups->list($clubId) === [], 'group deleted');

    // #82: a text with several lines, longer than a short text may be, through the database and the CSV export and import
    $customFields = svc(\OCA\Verein\Service\CustomFieldService::class);
    $remarks = $customFields->create($clubId, ['label' => 'CI Bemerkungen', 'type' => 'longtext']);
    $text = "Erste Zeile; mit \"Zitat\"\n\n" . str_repeat('ä', 4000);
    $customFields->saveValues($clubId, $late->getId(), $customFields->validateValues($clubId, [$remarks->getId() => str_replace("\n", "\r\n", $text)], false));
    check($customFields->valuesFor($clubId, $late->getId()) === [$remarks->getId() => $text], 'a long text keeps its line breaks in the database');
    $exported = svc(\OCA\Verein\Service\Export\CsvExporter::class)->export([['CI Rundlauf', $customFields->display($remarks, $text)]], ['Name', 'CI Bemerkungen'], 'ci')['content'];
    check($import->plan($clubId, $exported, true)['counts'] === ['ok' => 1, 'error' => 0, 'duplicate' => 0], 'an exported text with line breaks is one line of the import');
    $customFields->delete($clubId, $remarks->getId());
    check($customFields->valuesFor($clubId, $late->getId()) === [], 'deleting the field removes its values');
    // #83: colored choices, added to and removed from several members at once
    $status = $customFields->create($clubId, ['label' => 'CI Status', 'type' => 'multiselect', 'options' => "Adresse prüfen\nErledigt", 'optionColors' => '{"Adresse prüfen":"red"}']);
    check($customFields->fields($clubId)[0]->getOptionColorMap() === ['Adresse prüfen' => 'red'], 'color of a choice stored (migration + entity)');
    $customFields->saveValues($clubId, $late->getId(), [$status->getId() => '["Erledigt"]']);
    $bulk = svc(\OCA\Verein\Service\MemberBulkService::class);
    $added = $bulk->run($clubId, [$late->getId(), $former->getId()], 'field', ['fieldId' => $status->getId(), 'value' => '["Adresse prüfen"]', 'mode' => 'add'], true);
    check($added['changed'] === 2 && $customFields->valuesFor($clubId, $late->getId())[$status->getId()] === '["Adresse prüfen","Erledigt"]', 'a label is added, the others stay');
    $bulk->run($clubId, [$late->getId(), $former->getId()], 'field', ['fieldId' => $status->getId(), 'value' => '["Adresse prüfen"]', 'mode' => 'remove'], true);
    check($customFields->valuesFor($clubId, $late->getId()) === [$status->getId() => '["Erledigt"]'] && $customFields->valuesFor($clubId, $former->getId()) === [], 'and removed again, the others stay');
    $customFields->delete($clubId, $status->getId());

    $members->update($clubId, $late->getId(), ['name' => 'CI Spät', 'firstName' => 'Lea', 'joinDate' => '2025-10-15', 'birthDate' => '1990-05-05', 'gender' => 'W', 'role' => 'member']);
    // #68: only the leave date, checked against the revision of a fresh read (the row locks are real SQL on every database)
    $read = $members->find($clubId, $late->getId());
    check($read->revision() === $members->find($clubId, $late->getId())->revision(), 'two reads give the same revision');
    $members->setLeaveDate($clubId, $late->getId(), '2099-12-31', false, $read->revision());
    $after = $members->find($clubId, $late->getId());
    check(str_starts_with((string)$after->getLeaveDate(), '2099-12-31') && $after->getBirthDate() !== null && $after->getGender() === 'W', 'leave date set alone, the rest kept');
    try {
        $members->setLeaveDate($clubId, $late->getId(), '2099-11-30', false, $read->revision());
        check(false, 'an outdated revision was accepted');
    } catch (\OCA\Verein\Exception\ConflictException $e) {
        check(str_starts_with((string)$members->find($clubId, $late->getId())->getLeaveDate(), '2099-12-31'), 'an outdated revision is refused (412) and nothing changes');
    }
    $members->setLeaveDate($clubId, $late->getId(), null, false, $after->revision());
    check($members->find($clubId, $late->getId())->getLeaveDate() === null, 'leave date cleared again');
    $xml = svc(\OCA\Verein\Service\AssociationReportService::class)->xml($clubId, '2026-01-01', '123', 'Kai', '59');
    check(str_contains($xml, '<Jahrgang>1990</Jahrgang>') && str_contains($xml, '<AnzahlW>1</AnzahlW>'), 'gender stored and counted in the association report');

    // fee run 2025 with pro-rata: Kai and Lea joined in October 2025 -> 3/12
    $run = svc(FeeRunService::class)->run($clubId, 2025, '2025-03-31', null, true);
    $amounts = array_column($run['included'], 'amount', 'name');
    check($run['created'] === 3, 'fee run 2025 created 3 fees (Müller, Kai, Lea; honorary is fee-free) (got ' . $run['created'] . ': ' . json_encode($amounts) . ')');
    check(($amounts['Kai CI Jung'] ?? null) === 3.0 && ($amounts['Lea CI Spät'] ?? null) === 6.0, 'pro-rata amounts 3.00 and 6.00');
    $again = svc(FeeRunService::class)->run($clubId, 2025, '2025-03-31', null, true);
    check($again['created'] === 0, 'repeating the fee run creates nothing (and the audit entry with entity id 0 inserts)');

    $fees = svc(FeeService::class);
    check($fees->flagOverdue($clubId) === 3, 'three fees flagged overdue');
    $leaFee = array_values(array_filter($fees->findAll($clubId), fn ($f) => $f->getMemberId() === $late->getId()))[0];
    check($fees->markPaid($clubId, [$leaFee->getId()]) === 1, 'one fee marked paid');

    // dunning: Müller and Kai still owe (Lea paid, the deactivated person got no fee)
    $dunning = svc(DunningService::class);
    $d = $dunning->run($clubId, 14, 14);
    check($d['dunned'] === 2 && count($d['feeIds']) === 2, 'dunning run: 2 letters (got ' . $d['dunned'] . ')');
    check($dunning->plan($clubId, 14, 14)['included'] === [], 'a second run within the interval sends nothing');
    $levels = array_count_values(array_map(fn ($f) => $f->getDunningLevel(), svc(FeeMapper::class)->findByClub($clubId)));
    check(($levels[1] ?? 0) === 2, 'two fees at dunning level 1 in the database');
    $pdf = svc(PdfExporter::class)->exportDunningLetters($dunning->letters($clubId, $d['feeIds'], 14));
    check(str_starts_with($pdf['content'], '%PDF') && preg_match_all('/\/Type\s*\/Page[^s]/', $pdf['content']) === 2, 'dunning letters: a 2-page PDF (TCPDF installed)');

    // removing a member keeps the fee with the name, also when the person is deleted (real SQL on every database)
    $gone = $members->create($other->getId(), ['name' => 'CI Entfernt', 'firstName' => 'Eva', 'joinDate' => '2020-01-01']);
    $goneFee = $fees->create($other->getId(), $gone->getId(), 9.0, 'open', '2026-01-01');
    $members->remove($other->getId(), $gone->getId(), true);
    $kept = $fees->find($other->getId(), $goneFee->getId());
    check($kept->getMemberName() === 'Eva CI Entfernt' && $kept->getStatus() === 'cancelled', 'fee of a removed member stays with the name, open fee cancelled');
    svc(\OCA\Verein\Db\FeeMapper::class)->clearMemberName($gone->getId());
    check($fees->find($other->getId(), $goneFee->getId())->getMemberName() === null, 'kept name can be cleared');
    $fees->delete($other->getId(), $goneFee->getId());

    // members pay by themselves: renewing (at most one period ahead, once) and donations
    $feeRun = svc(FeeRunService::class);
    $payer = svc(MemberService::class)->create($clubId, ['name' => 'CI Zahler', 'firstName' => 'Kim', 'joinDate' => '2015-01-01']);
    $renewed = [];
    while (($renewal = $feeRun->renewal($clubId, $payer->getId())) !== null && count($renewed) < 5) {
        $renewed[] = $feeRun->renew($clubId, $payer->getId(), $renewal['period'], $renewal['amount'])->getId();
    }
    check(count($renewed) === 2, 'renewed for the current and the next period, not further');
    array_map(fn (int $id) => $fees->delete($clubId, $id), $renewed);
    $clubs->update($clubId, ['name' => 'CI Verein', 'donationsEnabled' => true]);
    check($clubs->find($clubId)->getDonationsEnabled() === true, 'donations switched on');
    $clubs->update($clubId, ['name' => 'CI Verein', 'street' => 'Vereinsweg 1', 'postalCode' => '12345', 'city' => 'Musterstadt', 'donationsEnabled' => false]);
    $donations = svc(\OCA\Verein\Db\DonationMapper::class);
    $donation = new \OCA\Verein\Db\Donation();
    $donation->setClubId($clubId);
    $donation->setMemberId($payer->getId());
    $donation->setAmountCents(2500);
    $donation->setPaymentId('tr_ci');
    $donation->setCreatedAt(gmdate('Y-m-d H:i:s'));
    $donation = $donations->insert($donation);
    check($donations->hasOpen($clubId) && !$donations->hasOpen($clubId + 1) && $donations->findPaidByClub($clubId) === [], 'donation not paid yet');
    check($donations->markPaid($donation->getId(), '2026-12-25 00:30:00') && !$donations->markPaid($donation->getId(), '2026-12-26 00:30:00'), 'donation marked as paid once');
    check($donations->findPaidByMember($payer->getId())[0]->getPaidAt() === '2026-12-25 00:30:00' && !$donations->hasOpen($clubId), 'paid donation found');
    check(!$donations->deleteOpen($donation->getId()) && count($donations->findPaidByClub($clubId)) === 1, 'a paid donation is never discarded');
    $donations->delete($donation);
    svc(MemberService::class)->remove($clubId, $payer->getId());

    // Nextcloud account for a new member (no mail server here: Nextcloud's null transport accepts the email and drops it)
    svc(\OCP\IConfig::class)->setSystemValue('mail_smtpmode', 'null');
    svc(\OCP\IGroupManager::class)->createGroup('ci-members');
    $accounts = svc(\OCA\Verein\Service\MemberAccountService::class);
    $accounts->setGroup($clubId, 'ci-members');
    $newcomer = svc(MemberService::class)->create($clubId, ['name' => 'CI Neu', 'firstName' => 'Jörg', 'email' => 'neu@example.org']);
    $account = $accounts->provision($clubId, $newcomer, false);
    check(($account['type'] ?? '') === 'success' && str_contains($account['message'], 'joerg.ci.neu'), 'account created: ' . json_encode($account));
    check(svc(\OCP\IGroupManager::class)->isInGroup('joerg.ci.neu', 'ci-members') && svc(MemberService::class)->find($clubId, $newcomer->getId())->getUserId() === 'joerg.ci.neu', 'account linked and in the group');
    $twin = svc(MemberService::class)->create($clubId, ['name' => 'CI Zwilling', 'email' => 'NEU@example.org']);
    check($accounts->provision($clubId, $twin, true)['type'] === 'warning' && svc(MemberService::class)->find($clubId, $twin->getId())->getUserId() === null, 'an account belongs to one person only');
    $accounts->setGroup($clubId, null);
    svc(MemberService::class)->remove($clubId, $twin->getId());
    svc(MemberService::class)->remove($clubId, $newcomer->getId());
    svc(\OCP\IUserManager::class)->get('joerg.ci.neu')->delete();

    // a group of the club connected to a new Nextcloud group: in, by hand, out again
    $nc = svc(\OCA\Verein\Service\NextcloudGroupService::class);
    $clubGroup = $groups->create($clubId, ['name' => 'CI Verbunden']);
    $person = svc(MemberService::class)->create($clubId, ['name' => 'CI Konto', 'joinDate' => '2020-01-01']);
    svc(MemberService::class)->linkAccount($clubId, $person->getId(), 'admin');
    $stay = $groups->addMember($clubId, $clubGroup->getId(), $person->getId(), '2020-01-01');
    $gid = $nc->connectNew($clubId, $clubGroup->getId())->getNcGroup();
    svc(\OCP\IGroupManager::class)->get($gid)->addUser(svc(\OCP\IUserManager::class)->get('ci-user'));
    $nc->sync();
    $nc->sync();
    $inGroup = fn (string $uid) => svc(\OCP\IGroupManager::class)->isInGroup($uid, $gid);
    check($inGroup('admin') && $inGroup('ci-user') && count(svc(\OCA\Verein\Db\NextcloudAccessMapper::class)->findAll()) === 1, "connected Nextcloud group $gid: member added");
    $groups->updatePeriod($clubId, $stay->getId(), '2020-01-01', '2020-12-31');
    $nc->sync();
    check(!$inGroup('admin') && $inGroup('ci-user') && svc(\OCA\Verein\Db\NextcloudAccessMapper::class)->findAll() === [], 'left the group: taken out, whoever was added by hand stays');
    svc(\OCP\IGroupManager::class)->get($gid)->delete();
    check(svc(\OCA\Verein\Db\ClubGroupMapper::class)->find($clubGroup->getId())->getNcGroup() === null, 'deleted Nextcloud group is disconnected');
    $groups->delete($clubId, $clubGroup->getId());
    svc(MemberService::class)->remove($clubId, $person->getId());

    // audit log paging over real rows
    $log = svc(AuditLogMapper::class);
    $page1 = $log->findByClub($clubId, null, null, 5);
    $page2 = $log->findByClub($clubId, null, null, 5, $page1[4]->getId());
    check(count($page1) === 5 && count($page2) > 0 && $page2[0]->getId() < $page1[4]->getId(), 'audit log pages backwards with beforeId');
    check($log->findByClub($clubId, 'fee_run') !== [], 'fee run audit entries exist');

    // anonymize a person who left
    $anon = $members->anonymize($former->getId());
    check($anon->getName() === 'Anonymisiert' && $anon->getEmail() === '' && $anon->getAnonymizedAt() !== null, 'former member anonymized');

    // a role for the non-admin CI user: finance only, only in this club
    $roles = svc(RoleService::class);
    $role = $roles->createRole('CI Kasse', 'custom', null, ['verein.finance.read', 'verein.finance.write']);
    $roles->assignRole('ci-user', $role->getId(), $clubId);

    // a deleted account must not leave rights or a linked person to the next one with the same name
    $users = svc(\OCP\IUserManager::class);
    $account = $users->createUser('ci-gone', 'ci-Gone-Passwort-4711');
    $linked = $members->create($clubId, ['name' => 'CI Konto', 'userId' => 'ci-gone']);
    $roles->assignRole('ci-gone', $role->getId(), $clubId);
    check($roles->userHasPermission('ci-gone', 'verein.finance.read', $clubId), 'account with a role');
    $account->delete();
    check($roles->getUserRoles('ci-gone') === [] && $members->find($clubId, $linked->getId())->getUserId() === null, 'deleting the account removes its roles and the link');
    $members->remove($clubId, $linked->getId());

    $backup = svc(BackupService::class)->createBackup();
    check(str_starts_with($backup['name'], 'verein-backup-') || $backup['size'] > 0, 'backup written to app data: ' . $backup['name']);

    file_put_contents($stateFile, json_encode([
        'clubId' => $clubId,
        'otherClubId' => $other->getId(),
        'backup' => $backup['name'],
        'counts' => svc(BackupService::class)->currentCounts(),
        'deleteMember' => $byName['CI Jung']->getId(),
        'leaveMember' => $late->getId(),
    ]));
    echo "state written\n";
    finish(0);
}

$state = json_decode((string)file_get_contents($stateFile), true);
if ($mode === 'mutate') {
    svc(MemberService::class)->remove($state['clubId'], $state['deleteMember'], true);
    $counts = svc(BackupService::class)->currentCounts();
    check($counts['verein_members'] === $state['counts']['verein_members'] - 1, 'a member was removed before the restore');
    finish(0);
}
if ($mode === 'calendar') {
    // 1) the app calendar (ClubCalendarProvider): only for users in one of the club's calendar groups
    $groups = svc(\OCP\IGroupManager::class);
    $group = $groups->createGroup('ci-kalender');
    $group->addUser(svc(\OCP\IUserManager::class)->get('ci-user'));
    $clubs = svc(ClubService::class);
    $club = $clubs->find($state['clubId']);
    $clubs->update($club->getId(), ['name' => $club->getName(), 'street' => $club->getStreet(), 'postalCode' => $club->getPostalCode(),
        'city' => $club->getCity(), 'calendarGroups' => 'ci-kalender']);
    $provider = svc(\OCA\Verein\Calendar\ClubCalendarProvider::class);
    $cals = $provider->getCalendars('principals/users/ci-user');
    check(count($cals) === 1 && $cals[0]->getDisplayName() === svc(\OCP\L10N\IFactory::class)->get('verein')->t('Club events %s', ['CI Verein']), 'ci-user (in the calendar group) gets the club calendar');
    check($provider->getCalendars('principals/users/admin') === [], 'admin (not in the group) gets no club calendar');
    // active members of the run: Müller, Jung, Mitglied (honorary), Spät -> birthday + anniversary each; paused/former/anonymized none
    $events = $cals[0]->search('');
    check(count($events) === 8, 'club calendar has 8 events (got ' . count($events) . ')');
    check((string)$events[0]['UID'] !== '', 'events answer $event[\'UID\'] like Nextcloud\'s AppCalendar reads them');

    // 2) the one-time cleanup of the old stored calendar, as it existed up to 0.17
    $backend = Server::get('OCA\\DAV\\CalDAV\\CalDavBackend');
    $calId = $backend->createCalendar('principals/users/admin', 'vereinstermine-ci', ['{DAV:}displayname' => 'Vereinstermine CI Verein']);
    $backend->createCalendarObject($calId, 'verein-member-1-birthday.ics',
        "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:verein-member-1-birthday@verein\r\nDTSTAMP:20260101T000000Z\r\nDTSTART;VALUE=DATE:19800201\r\nRRULE:FREQ=YEARLY\r\nSUMMARY:x\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");
    $club = $clubs->find($state['clubId']);
    $club->setCalendarUri('vereinstermine-ci');
    svc(\OCA\Verein\Db\ClubMapper::class)->update($club);
    $output = new class implements \OCP\Migration\IOutput {
        public array $lines = [];
        public function debug(string $message): void { $this->lines[] = $message; }
        public function info($message) { $this->lines[] = $message; }
        public function warning($message) { $this->lines[] = 'WARNING ' . $message; }
        public function startProgress($max = 0) {}
        public function advance($step = 1, $description = '') {}
        public function finishProgress() {}
    };
    $step = svc(\OCA\Verein\Migration\RemoveLegacyCalendars::class);
    $step->run($output);
    echo '     repair output: ' . implode(' | ', $output->lines) . "\n";
    check($backend->getCalendarByUri('principals/users/admin', 'vereinstermine-ci') === null, 'old stored calendar deleted by the repair step');
    check($clubs->find($state['clubId'])->getCalendarUri() === null, 'club no longer points to an old calendar');
    $again = clone $output;
    $again->lines = [];
    $step->run($again);
    check($again->lines === [], 'second run of the repair step does nothing');
    finish(0);
}
if ($mode === 'addressbook') {
    // the club address book (Contacts\ClubAddressBookProvider): only for users in one of the club's address book groups
    $groups = svc(\OCP\IGroupManager::class);
    $group = $groups->createGroup('ci-adressbuch');
    $group->addUser(svc(\OCP\IUserManager::class)->get('ci-user'));
    $clubs = svc(ClubService::class);
    $club = $clubs->find($state['clubId']);
    $provider = svc(\OCA\Verein\Contacts\ClubAddressBookProvider::class);
    check($provider->fetchAllForAddressBookHome('principals/users/ci-user') === [], 'no address book while the club has no address book groups');
    $clubs->update($club->getId(), ['name' => $club->getName(), 'street' => $club->getStreet(), 'postalCode' => $club->getPostalCode(),
        'city' => $club->getCity(), 'calendarGroups' => $club->getCalendarGroupsArray(), 'addressBookGroups' => 'ci-adressbuch', 'addressBookFields' => 'address,birthDate']);
    $books = $provider->fetchAllForAddressBookHome('principals/users/ci-user');
    $uri = \OCA\Verein\Contacts\ClubAddressBookProvider::URI_PREFIX . $club->getId();
    check(count($books) === 1 && $books[0]->getName() === 'z-app-generated--verein--' . $uri, 'ci-user (in the address book group) gets the club address book');
    check($provider->hasAddressBookInAddressBookHome('principals/users/ci-user', $uri), 'ci-user can open it by its uri');
    check($provider->fetchAllForAddressBookHome('principals/users/admin') === [], 'admin (not in the group) gets no club address book');
    check($provider->getAddressBookInAddressBookHome('principals/users/admin', $uri) === null, 'admin cannot open it by its uri either');
    check(!$provider->hasAddressBookInAddressBookHome('principals/users/ci-user', \OCA\Verein\Contacts\ClubAddressBookProvider::URI_PREFIX . $state['otherClubId']), 'the other club (no groups) is not visible');
    // active members of the run: Müller, Jung, Mitglied (honorary), Spät; paused/former/anonymized are not in it
    $cards = $books[0]->getChildren();
    check(count($cards) === 4, 'club address book has 4 cards (got ' . count($cards) . ')');
    $byName = function () use ($provider): array {
        $out = [];
        foreach ($provider->fetchAllForAddressBookHome('principals/users/ci-user')[0]->getChildren() as $card) {
            $vcard = \Sabre\VObject\Reader::read($card->get());
            $out[(string)$vcard->FN] = ['vcard' => $vcard, 'etag' => $card->getETag()];
        }
        return $out;
    };
    $before = $byName();
    $mueller = $before['Jördis CI Müller']['vcard'] ?? null;
    check($mueller !== null && str_contains((string)$mueller->ADR, 'Musterweg 1') && str_contains((string)$mueller->BDAY, '1980')
        && (string)$mueller->ORG === 'CI Verein', 'card with address, date of birth and club');
    check(isset($before['Lea CI Spät']) && $before['Lea CI Spät']['vcard']->TEL === null, 'no phone on the card while the member has none');
    // a change in the club app shows up at the next request - nothing to sync
    $members = svc(MemberService::class);
    foreach ($members->findAll($club->getId()) as $m) {
        if ($m->getName() === 'CI Spät') {
            $members->update($club->getId(), $m->getId(), ['name' => 'CI Spät', 'firstName' => 'Lea', 'joinDate' => '2025-10-15', 'birthDate' => '1990-05-05',
                'gender' => 'W', 'role' => 'member', 'phone' => '+49 170 1234567', 'email' => 'lea@example.org',
                'street' => 'Musterweg 4', 'postalCode' => '12345', 'city' => 'Musterstadt']);
        }
    }
    $after = $byName();
    $lea = $after['Lea CI Spät']['vcard'] ?? null;
    check($lea !== null && (string)$lea->TEL === '+49 170 1234567' && (string)$lea->EMAIL === 'lea@example.org' && str_contains((string)$lea->ADR, 'Musterweg 4'),
        'phone, email and address appear right after the change');
    check($after['Lea CI Spät']['etag'] !== $before['Lea CI Spät']['etag'] && $after['Jördis CI Müller']['etag'] === $before['Jördis CI Müller']['etag'],
        'only the changed card gets a new ETag');

    // #69: a photo shows only with the club's field and the member's release; real TEXT column on every database
    $photos = svc(\OCA\Verein\Service\MemberPhotoService::class);
    $leaId = null;
    foreach ($members->findAll($club->getId()) as $m) {
        if ($m->getName() === 'CI Spät') {
            $leaId = $m->getId();
        }
    }
    $img = imagecreatetruecolor(800, 600);
    imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 200));
    ob_start();
    imagejpeg($img);
    $meta = $photos->store($club->getId(), $leaId, (string)ob_get_clean());
    check(getimagesizefromstring($photos->image($club->getId(), $leaId)['data'])[0] === 512 && getimagesizefromstring($photos->image($club->getId(), $leaId, true)['data'])[0] === 64,
        'photo stored reduced to 512 px with a 64 px thumbnail');
    check($byName()['Lea CI Spät']['vcard']->PHOTO === null, 'no PHOTO before the release');
    $photos->setInAddressBook($club->getId(), $leaId, true);
    check($byName()['Lea CI Spät']['vcard']->PHOTO === null, 'no PHOTO while the club has not switched photos on');
    $clubs->update($club->getId(), ['name' => $club->getName(), 'street' => $club->getStreet(), 'postalCode' => $club->getPostalCode(),
        'city' => $club->getCity(), 'calendarGroups' => $club->getCalendarGroupsArray(), 'addressBookGroups' => 'ci-adressbuch', 'addressBookFields' => 'address,birthDate,photo']);
    $withPhoto = $byName();
    check($withPhoto['Lea CI Spät']['vcard']->PHOTO !== null && sha1($withPhoto['Lea CI Spät']['vcard']->PHOTO->getValue()) === $meta['hash']
        && $withPhoto['Lea CI Spät']['etag'] !== $after['Lea CI Spät']['etag'] && $withPhoto['Jördis CI Müller']['vcard']->PHOTO === null,
        'PHOTO on the released card only, with a new ETag');
    check(isset(svc(\OCA\Verein\Db\MemberPhotoMapper::class)->metaByClub($club->getId())[$leaId]), 'photo listed for the club');
    $photos->delete($club->getId(), $leaId);
    check($byName()['Lea CI Spät']['vcard']->PHOTO === null, 'removing the photo removes PHOTO');
    finish(0);
}
if ($mode === 'verify') {
    $counts = svc(BackupService::class)->currentCounts();
    foreach ($state['counts'] as $table => $n) {
        check(($counts[$table] ?? -1) === $n, "after restore $table has $n rows (got " . ($counts[$table] ?? 'none') . ')');
    }
    finish(0);
}
fwrite(STDERR, "unknown mode $mode\n");
finish(2);
