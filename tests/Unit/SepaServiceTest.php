<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubAccount;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\FeeRate;
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Service\Clock;
use OCA\Verein\Service\ClubService;
use OCA\Verein\Service\SepaService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SepaServiceTest extends TestCase {
    private const CLUB = 4;
    /** 2026-04-01 12:00 in Berlin, a Wednesday right before Easter (Good Friday 3 April, Easter Monday 6 April) */
    private const NOW = 1775037600;
    /**
     * The official ISO 20022 schema. Not committed (ISO licence); CI downloads it, locally:
     *   curl -fsSL -o tests/fixtures/pain.008.001.02.xsd https://raw.githubusercontent.com/php-sepa-xml/php-sepa-xml/e5cfc5748cec9b02f7d3ca06012bf150ad3c8c2e/doc/ISO20022/pain/008/001/pain.008.001.02.xsd
     * (sha256 1ce9e574ad74f48e33d956d876bfe32c7aa9cd57aef95941cdbf251b0fc6d9ad, checked in CI)
     */
    private const SCHEMA = __DIR__ . '/../fixtures/pain.008.001.02.xsd';
    /**
     * pain.008.001.08 (#90), same source and download step:
     *   curl -fsSL -o tests/fixtures/pain.008.001.08.xsd https://raw.githubusercontent.com/php-sepa-xml/php-sepa-xml/e5cfc5748cec9b02f7d3ca06012bf150ad3c8c2e/doc/ISO20022/pain/008/001/pain.008.001.08.xsd
     * (sha256 3b2efe2239fceea22b17eb980df58c8b80db7322cf7781f8fd64ee8d17696210)
     */
    private const SCHEMA_08 = __DIR__ . '/../fixtures/pain.008.001.08.xsd';

    private FeeMapper&MockObject $fees;
    private MemberMapper&MockObject $members;
    private FeeRateMapper&MockObject $feeRates;
    private ClubService&MockObject $clubService;
    private ClubMapper&MockObject $clubs;
    private Clock $clock;
    private SepaService $service;

    /** @var array<int, Member> */
    private array $personsById = [];
    /** @var array<int, Membership> */
    private array $membershipsByMember = [];
    /** @var Fee[] */
    private array $openFees = [];
    private ClubAccount $account;

    protected function setUp(): void {
        $this->fees = $this->createMock(FeeMapper::class);
        $this->members = $this->createMock(MemberMapper::class);
        $groups = $this->createMock(\OCA\Verein\Db\ClubGroupMapper::class);
        $department = new \OCA\Verein\Db\ClubGroup();
        $department->setId(5);
        $department->setName('Abt. Fußball');
        $groups->method('findByClub')->willReturn([$department]);
        $this->feeRates = $this->createMock(FeeRateMapper::class);
        $this->feeRates->method('findByClub')->willReturn([$this->rate(1, 'Erwachsene', true), $this->rate(2, 'Jugend', false)]);
        $clubs = $this->createMock(ClubMapper::class);
        $this->clubService = $this->createMock(ClubService::class);

        $club = new Club();
        $club->setId(self::CLUB);
        $club->setName('Musterverein & Söhne');
        $clubs->method('find')->willReturn($club);

        $this->account = new ClubAccount();
        $this->account->setClubId(self::CLUB);
        $this->account->setIban('DE89370400440532013000');
        $this->account->setBic('COBADEFFXXX');
        $this->account->setCreditorId('DE98ZZZ09999999999');
        $this->clubService->method('resolveAccount')->willReturn($this->account);

        $this->fees->method('findByStatusesInClub')->willReturnCallback(fn () => $this->openFees);
        $this->members->method('find')->willReturnCallback(fn (int $id) => $this->personsById[$id]);
        // the club's members: every person with a membership here, the membership attached
        $this->members->method('findByClub')->willReturnCallback(function () {
            $out = [];
            foreach ($this->membershipsByMember as $memberId => $ms) {
                $m = clone $this->personsById[$memberId];
                $m->setMembership($ms);
                $out[] = $m;
            }
            return $out;
        });

        $time = $this->createMock(ITimeFactory::class);
        $time->method('getTime')->willReturn(self::NOW);
        $tz = $this->createMock(IDateTimeZone::class);
        $tz->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));

        $this->clubs = $clubs;
        $this->clock = new Clock($time, $tz);
        $this->service = new SepaService($this->fees, $this->members, $clubs, $this->clubService, $this->clock, l10n: SourceL10n::fromAppLanguage('de'), feeRates: $this->feeRates, groups: $groups);
    }

    /** Whoever could pay by link must not be debited as well. */
    public function testAFeeWithAnActivePaymentLinkIsNotCollected(): void {
        $links = $this->createMock(\OCA\Verein\Db\PaymentLinkMapper::class);
        $links->method('activeFeeIds')->with(self::CLUB)->willReturn([1 => true]);
        $service = new SepaService($this->fees, $this->members, $this->clubs, $this->clubService, $this->clock,
            l10n: SourceL10n::fromAppLanguage('de'), feeRates: $this->feeRates, paymentLinks: $links);
        $this->person(1, 'Erika', 'Mustermann', 'DE89370400440532013000');
        $this->mandate(1, '2026-01-01');
        $this->fee(1, 1, 24.0);
        $this->fee(2, 1, 10.0);

        $preview = $service->previewSepaExport(self::CLUB);

        $this->assertSame([[2]], array_column($preview['transactions'], 'feeIds'));
        $this->assertSame('hat einen aktiven Zahlungslink', $preview['skipped'][0]['reason']);
    }

    private function fee(int $id, int $memberId, float $amount, ?string $description = null, string $dueDate = '2026-03-01 00:00:00'): void {
        $fee = new Fee();
        $fee->setId($id);
        $fee->setMemberId($memberId);
        $fee->setAmount($amount);
        $fee->setDueDate($dueDate);
        $fee->setDescription($description);
        $this->openFees[] = $fee;
    }

    private function person(int $id, string $first, string $name, ?string $iban, ?string $bic = null): void {
        $m = new Member();
        $m->setId($id);
        $m->setFirstName($first);
        $m->setName($name);
        $m->setIban($iban);
        $m->setBic($bic);
        $this->personsById[$id] = $m;
    }

    private function mandate(int $memberId, ?string $date, ?string $reference = null): void {
        $ms = new Membership();
        $ms->setMemberId($memberId);
        $ms->setClubId(self::CLUB);
        $ms->setMandateDate($date);
        $ms->setMandateReference($reference);
        $this->membershipsByMember[$memberId] = $ms;
    }

    private function rate(int $id, string $name, bool $default): FeeRate {
        $rate = new FeeRate();
        $rate->setId($id);
        $rate->setName($name);
        $rate->setIsDefault($default);
        return $rate;
    }

    private function bookingFixture(): void {
        $this->person(1, 'Anna', 'Neu', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->person(2, 'Ben', 'Alt', 'DE02120300000000202051');
        $this->mandate(2, '2021-01-05');
        $this->membershipsByMember[2]->setFeeRateId(2);
        $this->person(3, 'Cara', 'Ohne', null);
        $this->mandate(3, '2021-01-05');
        $this->fee(11, 1, 60.0, 'Beitrag 2026');
        $this->openFees[0]->setPeriod('2026');
        $this->fee(12, 1, 20.5, 'Aufnahme');
        $this->openFees[1]->setPeriod('join');
        $this->fee(13, 2, 30.0, 'Beitrag 2026');
        $this->openFees[2]->setPeriod('2026');
        $this->fee(14, 2, 5.0, 'Von Hand');
        $this->fee(15, 3, 99.0, 'Beitrag 2026');
        $this->openFees[4]->setPeriod('2026');
    }

    public function testGroupFeesAreOneDebitAndShownPerGroupInTheSummary(): void {
        $this->person(1, 'Anna', 'Neu', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(11, 1, 60.0, 'Mitgliedsbeitrag 2026');
        $this->openFees[0]->setPeriod('2026');
        $this->fee(12, 1, 30.0, 'Beitrag Abt. Fußball 2026');
        $this->openFees[1]->setPeriod('2026');
        $this->openFees[1]->setGroupId(5);

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertCount(1, $preview['transactions'], 'one debit, banks charge per debit');
        $this->assertSame('Mitgliedsbeitrag 2026, Beitrag Abt. Fußball 2026', $preview['transactions'][0]['reference']);
        $this->assertSame(['fee', 'group'], array_column($preview['bookings'], 'kind'));
        $this->assertSame(['Erwachsene', 'Abt. Fußball'], array_column($preview['bookings'], 'category'));
    }

    public function testTheBookingSummaryShowsWhatTheCollectionIsMadeOf(): void {
        $this->bookingFixture();

        $preview = $this->service->previewSepaExport(self::CLUB);

        $date = $preview['collectionDate'];
        $this->assertSame([
            ['collectionDate' => $date, 'kind' => 'fee', 'category' => 'Erwachsene', 'count' => 1, 'cents' => 6000],
            ['collectionDate' => $date, 'kind' => 'fee', 'category' => 'Jugend', 'count' => 1, 'cents' => 3000],
            ['collectionDate' => $date, 'kind' => 'admission', 'category' => 'Erwachsene', 'count' => 1, 'cents' => 2050],
            ['collectionDate' => $date, 'kind' => 'other', 'category' => '', 'count' => 1, 'cents' => 500],
        ], $preview['bookings']);
        $this->assertSame((int)round($preview['totalAmount'] * 100), array_sum(array_column($preview['bookings'], 'cents')), 'adds up to the file');
    }

    public function testTheBookingSummaryFileHasNoNames(): void {
        $this->bookingFixture();

        $summary = $this->service->bookingSummary(self::CLUB);

        $this->assertCount(5, $summary['headers']);
        $this->assertSame(['Erwachsene', 1, '60,00'], array_slice($summary['data'][0], 2));
        $this->assertSame(['', 1, '5,00'], array_slice($summary['data'][3], 2));
        $text = json_encode($summary, JSON_UNESCAPED_UNICODE);
        foreach (['Anna', 'Neu', 'Ben', 'Alt', 'Cara', 'DE02'] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
    }

    public function testNothingToCollectMeansNoBookingSummary(): void {
        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $this->service->bookingSummary(self::CLUB);
    }

    public function testOnlyMembersWithIbanAndMandateAreCollectedTheRestIsReportedWithReason(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05', 'ANNA-1');
        $this->fee(10, 1, 12.5);
        $this->person(2, 'Bernd', 'OhneIban', null);
        $this->mandate(2, '2021-01-05');
        $this->fee(11, 2, 7.0);
        $this->person(3, 'Carla', 'OhneMandat', 'DE02120300000000202051');
        $this->mandate(3, null);
        $this->fee(12, 3, 9.0);

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(1, $preview['transactionCount']);
        $this->assertSame(12.5, $preview['totalAmount']);
        $this->assertSame('Anna Ok', $preview['transactions'][0]['memberName']);
        $this->assertCount(2, $preview['skipped']);
        $reasons = array_column($preview['skipped'], 'reason', 'memberName');
        $this->assertStringContainsString('IBAN', $reasons['Bernd OhneIban']);
        $this->assertStringContainsString('Mandat', $reasons['Carla OhneMandat']);
    }

    public function testAFeeOfARemovedMemberIsReportedButNotCollected(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 12.5);
        // person 77 is gone entirely; only the fee with the kept name is left
        $this->fee(11, 77, 7.0);
        $kept = array_values(array_filter($this->openFees, fn ($f) => $f->getId() === 11))[0];
        $kept->setMemberName('Paula Ausgetreten');

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(1, $preview['transactionCount']);
        $this->assertSame(['Paula Ausgetreten' => 'nicht mehr Mitglied dieses Vereins'], array_column($preview['skipped'], 'reason', 'memberName'));
    }

    public function testSeveralFeesOfOneMemberOnOneDayAreOneDebit(): void {
        $this->person(1, 'Anna', 'Neu', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(11, 1, 60.0, 'Mitgliedsbeitrag 2026');
        $this->fee(12, 1, 20.0, 'Aufnahmegebühr');

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertCount(1, $preview['transactions']);
        $this->assertEquals(80.0, $preview['transactions'][0]['amount']);
        $this->assertSame([11, 12], $preview['transactions'][0]['feeIds']);
        $this->assertSame('Mitgliedsbeitrag 2026, Aufnahmegebühr', $preview['transactions'][0]['reference']);
    }

    public function testAPayerIsDebitedOnceForEveryoneTheyPayFor(): void {
        $this->person(1, 'Anna', 'Muster', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->person(2, 'Ben', 'Muster', '');
        $this->mandate(2, '');
        $this->membershipsByMember[2]->setPayerMemberId(1);
        $this->person(3, 'Cleo', 'Muster', '');
        $this->mandate(3, '');
        $this->membershipsByMember[3]->setPayerMemberId(1);
        $this->person(4, 'Dora', 'Einzeln', 'DE02120300000000202051');
        $this->mandate(4, '2021-01-05');
        $this->fee(10, 1, 24.0, 'Beitrag 2026');
        $this->fee(11, 2, 12.0, 'Beitrag 2026');
        $this->fee(12, 3, 12.0, 'Beitrag 2026');
        $this->fee(13, 4, 24.0, 'Beitrag 2026');

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(2, $preview['transactionCount']);
        $this->assertSame([], $preview['skipped']);
        $byName = array_column($preview['transactions'], null, 'memberName');
        $bundle = $byName['Anna Muster'];
        $this->assertEquals(48, $bundle['amount']);
        $this->assertSame([10, 11, 12], $bundle['feeIds']);
        $this->assertSame('Beitrag 2026 für Anna, Ben, Cleo', $bundle['reference']);
        $this->assertSame(['Anna', 'Ben', 'Cleo'], $bundle['forMembers']);
        $this->assertSame(1, $bundle['memberId']);
        $this->assertSame([], $byName['Dora Einzeln']['forMembers']);
        $this->assertEquals(72, $preview['totalAmount']);

        $file = $this->service->generateSepaXml(self::CLUB);
        $this->assertSame([10, 11, 12, 13], $file['feeIds']);
        $this->assertSame(2, substr_count($file['xml'], '<DrctDbtTxInf>'));
        $this->assertStringContainsString('<InstdAmt Ccy="EUR">48.00</InstdAmt>', $file['xml']);
    }

    public function testAPaperMandateWithoutDateUsesTheJoinDate(): void {
        $this->person(1, 'Anna', 'Papier', 'DE02120300000000202051');
        $this->mandate(1, null);
        $this->membershipsByMember[1]->setMandateOnPaper(true);
        $this->membershipsByMember[1]->setJoinDate('2010-05-01');
        $this->person(2, 'Ben', 'OhneEintritt', 'DE02120300000000202051');
        $this->mandate(2, null);
        $this->membershipsByMember[2]->setMandateOnPaper(true);
        $this->person(3, 'Cleo', 'OhneHaken', 'DE02120300000000202051');
        $this->mandate(3, null);
        $this->membershipsByMember[3]->setJoinDate('2010-05-01');
        $this->person(4, 'Dora', 'MitDatum', 'DE02120300000000202051');
        $this->mandate(4, '2021-01-05');
        $this->membershipsByMember[4]->setMandateOnPaper(true);
        $this->membershipsByMember[4]->setJoinDate('2010-05-01');
        foreach ([1, 2, 3, 4] as $id) {
            $this->fee(10 + $id, $id, 5.0);
        }

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(['Anna Papier' => '2010-05-01', 'Dora MitDatum' => '2021-01-05'], array_column($preview['transactions'], 'mandateDate', 'memberName'));
        $this->assertSame(['Ben OhneEintritt', 'Cleo OhneHaken'], array_column($preview['skipped'], 'memberName'));
    }

    public function testAPayerWhoLeftNoLongerCounts(): void {
        $this->person(1, 'Anna', 'Muster', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->membershipsByMember[1]->setLeaveDate('2025-12-31');
        $this->person(2, 'Ben', 'Muster', '');
        $this->mandate(2, '');
        $this->membershipsByMember[2]->setPayerMemberId(1);
        $this->fee(11, 2, 12.0);

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(0, $preview['transactionCount']);
        $this->assertSame(['Ben Muster' => 'keine IBAN hinterlegt'], array_column($preview['skipped'], 'reason', 'memberName'));
    }

    public function testDeactivatedMembersAreNotCollectedEvenWithIbanAndMandate(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 12.5);
        $this->person(2, 'Paula', 'Pausiert', 'DE02120300000000202051');
        $this->mandate(2, '2021-01-05');
        $this->membershipsByMember[2]->setDeactivated(true);
        $this->fee(11, 2, 7.0);

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(1, $preview['transactionCount']);
        $this->assertSame(['Paula Pausiert' => 'Mitglied deaktiviert'], array_column($preview['skipped'], 'reason', 'memberName'));
    }

    public function testMemberWithoutAnyMembershipInTheClubIsSkipped(): void {
        $this->person(1, 'Anna', 'Fremd', 'DE02120300000000202051');
        $this->fee(10, 1, 5.0); // no membership registered for anna in this club

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(0, $preview['transactionCount']);
        $this->assertCount(1, $preview['skipped']);
    }

    public function testGeneratedXmlCarriesMandateCreditorAndTotals(): void {
        $this->person(1, 'Anna', 'Ok & Co', 'DE02 1203 0000 0000 2020 51');
        $this->mandate(1, '2021-01-05', 'ANNA-1');
        $this->fee(10, 1, 12.5, 'Beitrag 2026');
        $this->person(2, 'Bernd', 'Keiner', null);
        $this->mandate(2, '2021-01-05');
        $this->fee(11, 2, 7.0);

        $result = $this->service->generateSepaXml(self::CLUB);

        $this->assertSame(1, $result['skippedCount']);
        $this->assertSame([10], $result['feeIds'], 'only the fees that are in the file');
        $xml = simplexml_load_string($result['xml']);
        $this->assertNotFalse($xml, 'XML must be well-formed');
        $ns = $xml->getNamespaces(true);
        $doc = $xml->children($ns['']);
        $pmt = $doc->CstmrDrctDbtInitn->PmtInf;

        $this->assertSame('12.50', (string)$doc->CstmrDrctDbtInitn->GrpHdr->CtrlSum);
        $this->assertSame('Musterverein + Soehne', (string)$pmt->Cdtr->Nm, 'SEPA character set: umlauts written out, & -> +');
        $this->assertSame('DE89370400440532013000', (string)$pmt->CdtrAcct->Id->IBAN);
        $this->assertSame('DE98ZZZ09999999999', (string)$pmt->CdtrSchmeId->Id->PrvtId->Othr->Id);

        $tx = $pmt->DrctDbtTxInf;
        $this->assertCount(1, $tx);
        $this->assertSame('ANNA-1', (string)$tx->DrctDbtTx->MndtRltdInf->MndtId);
        $this->assertSame('2021-01-05', (string)$tx->DrctDbtTx->MndtRltdInf->DtOfSgntr);
        $this->assertSame('Anna Ok + Co', (string)$tx->Dbtr->Nm);
        $this->assertSame('DE02120300000000202051', (string)$tx->DbtrAcct->Id->IBAN, 'spaces are stripped from the IBAN');
        $this->assertSame('Beitrag 2026', (string)$tx->RmtInf->Ustrd);
        // no BIC on the member -> IBAN-only marker instead of an empty BIC element
        $this->assertSame('NOTPROVIDED', (string)$tx->DbtrAgt->FinInstnId->Othr->Id);
    }

    public function testMandateReferenceFallsBackToAGeneratedOne(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05', null);
        $this->fee(10, 1, 5.0);

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame('M' . self::CLUB . '-1', $preview['transactions'][0]['mandateReference']);
    }

    public function testExportFailsWithNamesWhenNothingIsExportable(): void {
        $this->person(2, 'Bernd', 'Keiner', null);
        $this->mandate(2, '2021-01-05');
        $this->fee(11, 2, 7.0);

        $this->expectExceptionMessage('Bernd Keiner');
        $this->service->generateSepaXml(self::CLUB);
    }

    public function testExportFailsWhenThereAreNoOpenFeesAtAll(): void {
        $this->expectExceptionMessage('Keine offenen');
        $this->service->generateSepaXml(self::CLUB);
    }

    public function testExportRequiresACreditorId(): void {
        $this->account->setCreditorId('');
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);

        $this->expectExceptionMessage('Gläubiger-ID');
        $this->service->generateSepaXml(self::CLUB);
    }

    private function exportXml(string $format = SepaService::FORMAT_DEFAULT): \DOMDocument {
        $dom = new \DOMDocument();
        $this->assertTrue($dom->loadXML($this->service->generateSepaXml(self::CLUB, null, null, $format)['xml']));
        return $dom;
    }

    private function value(\DOMDocument $dom, string $path): string {
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('p', $dom->documentElement->namespaceURI);
        return (string)$xp->evaluate('string(' . $path . ')');
    }

    /** @return array<string, array{string, string}> */
    public static function formats(): array {
        return [
            'pain.008.001.02' => ['pain.008.001.02', self::SCHEMA, 'BIC'],
            'pain.008.001.08' => ['pain.008.001.08', self::SCHEMA_08, 'BICFI'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formats')]
    public function testFileIsValidAgainstTheOfficialSchema(string $format, string $schema, string $bicTag): void {
        if (!is_file($schema)) {
            if (getenv('CI')) {
                $this->fail('SEPA schema missing: ' . $schema . ' (see the download step in .github/workflows/tests.yml)');
            }
            $this->markTestSkipped('SEPA schema not downloaded, see the comment on SepaServiceTest::SCHEMA');
        }
        // everything that tends to break a file: umlauts, &, <, emoji, overlong names, spaces and
        // lower case in IBAN/BIC, with and without BIC, several cents that do not add up as floats
        $this->person(1, 'Jürgen', 'Müller-Lüdenscheidt & Söhne <GbR> 🎉 ' . str_repeat('x', 80), 'de02 1203 0000 0000 2020 51', 'cobadeffxxx');
        $this->mandate(1, '2021-01-05', 'ANNA-1');
        $this->fee(10, 1, 0.1, 'Beitrag 2026 – Ermäßigt “Jugend” ' . str_repeat('y', 150));
        $this->person(2, 'Zoë', 'Łukasz', 'DE02120300000000202051');
        $this->mandate(2, '2021-01-05');
        $this->fee(11, 2, 0.2);
        $this->account->setIban('de89 3704 0044 0532 0130 00');
        $this->account->setBic('');

        $dom = $this->exportXml($format);

        libxml_use_internal_errors(true);
        $valid = $dom->schemaValidate($schema);
        $errors = array_map(fn ($e) => trim($e->message), libxml_get_errors());
        libxml_clear_errors();
        $this->assertTrue($valid, implode("\n", $errors));

        $this->assertSame('0.30', $this->value($dom, '//p:GrpHdr/p:CtrlSum'), 'control sum in cents, not a float sum');
        $this->assertSame('Zoe Lukasz', $this->value($dom, '(//p:Dbtr/p:Nm)[2]'));
        $this->assertSame('COBADEFFXXX', $this->value($dom, '(//p:DbtrAgt//p:' . $bicTag . ')[1]'));
        $this->assertSame('DE89370400440532013000', $this->value($dom, '//p:CdtrAcct//p:IBAN'));
        $this->assertSame('SLEV', $this->value($dom, '//p:ChrgBr'));
    }

    public function testNamesAndReferenceUseOnlyTheSepaCharacterSetAndLengths(): void {
        $this->person(1, 'Jürgen', 'Müller & Co <GbR> ' . str_repeat('x', 80), 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0, 'Beitrag “Jugend” 2026 € ' . str_repeat('y', 150));

        $dom = $this->exportXml();

        $name = $this->value($dom, '//p:Dbtr/p:Nm');
        $this->assertStringStartsWith('Juergen Mueller + Co GbR x', $name);
        $this->assertSame(70, strlen($name));
        $ref = $this->value($dom, '//p:Ustrd');
        $this->assertLessThanOrEqual(140, strlen($ref));
        foreach ([$name, $ref, $this->value($dom, '//p:Cdtr/p:Nm')] as $text) {
            $this->assertMatchesRegularExpression("#^[A-Za-z0-9/\-?:().,'+ ]+$#", $text);
        }
    }

    public function testFeesWithDataTheBankWouldRejectAreSkippedWithAReason(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);
        $this->person(2, 'Null', 'Betrag', 'DE02120300000000202051');
        $this->mandate(2, '2021-01-05');
        $this->fee(11, 2, 0.0);
        $this->person(3, 'Falsche', 'Iban', 'DE02120300000000202052');
        $this->mandate(3, '2021-01-05');
        $this->fee(12, 3, 5.0);
        $this->person(4, 'Falsche', 'Bic', 'DE02120300000000202051', 'COBA');
        $this->mandate(4, '2021-01-05');
        $this->fee(13, 4, 5.0);
        $this->person(5, 'Spaeter', 'Unterschrieben', 'DE02120300000000202051');
        $this->mandate(5, '2026-04-02');
        $this->fee(14, 5, 5.0);
        $this->person(6, 'Kaputtes', 'Datum', 'DE02120300000000202051');
        $this->mandate(6, '05.01.2021');
        $this->fee(15, 6, 5.0);
        $this->person(7, 'Schlechte', 'Referenz', 'DE02120300000000202051');
        $this->mandate(7, '2021-01-05', 'Mandat//Ä');
        $this->fee(16, 7, 5.0);

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(1, $preview['transactionCount']);
        $this->assertSame([
            'Null Betrag' => 'Betrag ist null oder negativ',
            'Falsche Iban' => 'IBAN ist ungültig',
            'Falsche Bic' => 'BIC ist ungültig',
            'Spaeter Unterschrieben' => 'Unterschriftsdatum des Mandats liegt in der Zukunft',
            'Kaputtes Datum' => 'Unterschriftsdatum des Mandats ist ungültig',
            'Schlechte Referenz' => 'Mandatsreferenz enthält in SEPA unzulässige Zeichen (max. 35 Buchstaben, Ziffern und einfache Sonderzeichen)',
        ], array_column($preview['skipped'], 'reason', 'memberName'));
    }

    public function testMandateSignedTodayIsCollected(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2026-04-01 00:00:00');
        $this->fee(10, 1, 5.0);

        $dom = $this->exportXml();

        $this->assertSame('2026-04-01', $this->value($dom, '//p:DtOfSgntr'), 'a stored time is cut off');
    }

    public function testCollectionDateSkipsWeekendsAndTargetHolidays(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);

        // Wed 1 April + 5 TARGET days: Thu 2, (Good Friday, weekend, Easter Monday), Tue 7, Wed 8, Thu 9, Fri 10
        $this->assertSame('2026-04-10', $this->service->previewSepaExport(self::CLUB)['collectionDate']);
        $this->assertSame('2026-04-10', $this->value($this->exportXml(), '//p:ReqdColltnDt'));
    }

    public function testARequestedCollectionDateIsUsedByPreviewAndFile(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);

        // e.g. the date an advance notice named: Sat 25 April becomes the next TARGET day, Mon 27 April
        $this->assertSame('2026-04-27', $this->service->previewSepaExport(self::CLUB, null, '2026-04-25')['collectionDate']);
        $this->assertSame('2026-04-27', $this->service->previewSepaExport(self::CLUB, null, '2026-04-25')['transactions'][0]['collectionDate']);
        $dom = new \DOMDocument();
        $dom->loadXML($this->service->generateSepaXml(self::CLUB, null, '2026-04-25')['xml']);
        $this->assertSame('2026-04-27', $this->value($dom, '//p:ReqdColltnDt'));
        $this->assertSame('2026-04-10', $this->service->previewSepaExport(self::CLUB)['collectionDate'], 'without one: the earliest possible date, as before');
    }

    public function testARequestedCollectionDateBeforeTheEarliestPossibleIsRefused(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);

        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $this->expectExceptionMessage('10.04.2026');
        $this->service->previewSepaExport(self::CLUB, null, '2026-04-03');
    }

    public function testMessageIdIsUniquePerFileAndFitsTheSchema(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);

        $first = $this->value($this->exportXml(), '//p:MsgId');
        $second = $this->value($this->exportXml(), '//p:MsgId');

        $this->assertNotSame($first, $second, 'two exports in the same second must not share a message id');
        $this->assertStringStartsWith('VEREIN-' . self::CLUB . '-20260401', $first);
        $this->assertLessThanOrEqual(32, strlen($first));
    }

    public function testExportRefusesAnInvalidCreditorAccount(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);
        $this->account->setIban('DE89370400440532013001');

        $this->expectExceptionMessage('IBAN des Bankkontos ist ungültig');
        $this->service->generateSepaXml(self::CLUB);
    }

    public function testFeesAreNeverCollectedBeforeTheyAreDue(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 1.0, null, '2026-01-15 00:00:00');   // overdue: earliest date
        $this->fee(11, 1, 2.0, null, '2026-04-10 00:00:00');   // due on the earliest date itself
        $this->fee(12, 1, 3.0, null, '2026-04-18 00:00:00');   // Saturday within 14 days: next Monday
        $this->fee(13, 1, 4.0, null, '2026-04-24 00:00:00');   // exactly 14 days after the earliest date
        $this->fee(14, 1, 5.0, null, '2026-04-25 00:00:00');   // one day more: stays open
        $this->fee(15, 1, 6.0, null, '');                      // no due date: as soon as possible

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame('2026-04-10', $preview['collectionDate']);
        $this->assertSame(
            ['2026-04-10' => [10, 11, 15], '2026-04-20' => [12], '2026-04-24' => [13]],
            array_column($preview['transactions'], 'feeIds', 'collectionDate')
        );
        $this->assertSame([['Anna Ok', 'noch nicht fällig']], array_map(fn ($s) => [$s['memberName'], $s['reason']], $preview['skipped']));

        // one payment block per date, sums per block and in the header
        $dom = $this->exportXml();
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.02');
        $blocks = [];
        foreach ($xp->query('//p:PmtInf') as $pmt) {
            $blocks[$xp->evaluate('string(p:ReqdColltnDt)', $pmt)] = [
                (int)$xp->evaluate('string(p:NbOfTxs)', $pmt),
                $xp->evaluate('string(p:CtrlSum)', $pmt),
            ];
        }
        $this->assertSame(['2026-04-10' => [1, '9.00'], '2026-04-20' => [1, '3.00'], '2026-04-24' => [1, '4.00']], $blocks);
        $this->assertSame('16.00', $this->value($dom, '//p:GrpHdr/p:CtrlSum'));
        $this->assertSame('3', $this->value($dom, '//p:GrpHdr/p:NbOfTxs'));
        if (is_file(self::SCHEMA)) {
            $this->assertTrue($dom->schemaValidate(self::SCHEMA));
        }
    }

    public function testTheNewerFormatChangesOnlyNamespaceAndBicTag(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051', 'COBADEFFXXX');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 5.0);
        $this->account->setBic('GENODEF1S02');

        $old = $this->service->generateSepaXml(self::CLUB)['xml'];
        $new = $this->service->generateSepaXml(self::CLUB, null, null, 'pain.008.001.08')['xml'];

        $this->assertStringContainsString('xmlns="urn:iso:std:iso:20022:tech:xsd:pain.008.001.02"', $old, 'the old format stays the default');
        $this->assertStringContainsString('<BIC>COBADEFFXXX</BIC>', $old);
        $this->assertStringContainsString('xmlns="urn:iso:std:iso:20022:tech:xsd:pain.008.001.08"', $new);
        $this->assertStringContainsString('<BICFI>COBADEFFXXX</BICFI>', $new);
        $this->assertStringContainsString('<BICFI>GENODEF1S02</BICFI>', $new, 'the creditor agent too');
        $this->assertStringNotContainsString('<BIC>', $new);
        $this->assertStringNotContainsString('PstlAdr', $new, 'no address: not needed for SEPA debits');
    }

    public function testAnUnknownFormatIsRefused(): void {
        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $this->service->generateSepaXml(self::CLUB, null, null, 'pain.008.001.99');
    }

    public function testMembersOfTheClubAreNotLookedUpOneByOne(): void {
        for ($i = 1; $i <= 30; $i++) {
            $this->person($i, 'P' . $i, 'Mustermann', 'DE02120300000000202051');
            $this->mandate($i, '2021-01-05');
            $this->fee(100 + $i, $i, 5.0);
        }
        $this->members->expects($this->never())->method('find');

        $this->assertSame(30, $this->service->previewSepaExport(self::CLUB)['transactionCount']);
    }

    public function testDeceasedAccountHolderIsNotCollected(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->personsById[1]->setDeceased(true);
        $this->fee(10, 1, 30.0);

        $preview = $this->service->previewSepaExport(self::CLUB);

        $this->assertSame(0, $preview['transactionCount']);
        $this->assertSame('Kontoinhaber ist verstorben, das Mandat gilt nicht mehr', $preview['skipped'][0]['reason']);
    }

    /** @return array{0: SepaService, 1: \OCA\Verein\Db\SepaRunMapper&MockObject, 2: \OCP\IDBConnection&MockObject} */
    private function collectingService(): array {
        $db = $this->createMock(\OCP\IDBConnection::class);
        $runs = $this->createMock(\OCA\Verein\Db\SepaRunMapper::class);
        $service = new SepaService($this->fees, $this->members, $this->clubs, $this->clubService, $this->clock,
            l10n: SourceL10n::fromAppLanguage('de'), feeRates: $this->feeRates, db: $db, runs: $runs);
        return [$service, $runs, $db];
    }

    private function sepaRun(int $id, array $feeIds): \OCA\Verein\Db\SepaRun {
        $run = new \OCA\Verein\Db\SepaRun();
        $run->setId($id);
        $run->setClubId(self::CLUB);
        $run->setFeeIds(json_encode($feeIds));
        return $run;
    }

    public function testExportPutsItsFeesInCollectionAndRecordsTheRun(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 30.0);
        $this->fee(11, 1, 5.0);
        [$service, $runs, $db] = $this->collectingService();
        $this->clubs->expects($this->once())->method('lockForUpdate')->with(self::CLUB);
        $this->fees->expects($this->once())->method('moveStatusInClub')
            ->with(self::CLUB, [10, 11], ['open', 'overdue'], 'collecting', $this->anything())->willReturn(2);
        $stored = null;
        $runs->expects($this->once())->method('insert')->willReturnCallback(function ($run) use (&$stored) {
            $run->setId(77);
            $stored = $run;
            return $run;
        });
        $db->expects($this->once())->method('commit');

        $result = $service->export(self::CLUB, null, null, 'kassenwart');

        $this->assertSame(77, $result['runId']);
        $this->assertSame([10, 11], $stored->getFeeIdList());
        $this->assertSame(3500, $stored->getTotalCents());
        $this->assertSame('kassenwart', $stored->getCreatedBy());
        // what the collection is made up of is kept with it, without names, for the handover to the bookkeeping app (#91)
        $bookings = $stored->getBookingList();
        $this->assertCount(1, $bookings);
        $this->assertSame(2, $bookings[0]['count']);
        $this->assertSame(3500, $bookings[0]['cents']);
        $this->assertSame($result['collectionDate'], $bookings[0]['collectionDate']);
        $this->assertStringNotContainsString('Anna', (string)$stored->getBookings());
        $this->assertSame($bookings, $stored->jsonSerialize()['bookings']);
        $this->assertNull((new \OCA\Verein\Db\SepaRun())->getBookingList(), 'an older collection has none');
    }

    public function testExportIsRefusedWhenAFeeChangedMeanwhile(): void {
        $this->person(1, 'Anna', 'Ok', 'DE02120300000000202051');
        $this->mandate(1, '2021-01-05');
        $this->fee(10, 1, 30.0);
        $this->fee(11, 1, 5.0);
        [$service, $runs, $db] = $this->collectingService();
        $this->fees->method('moveStatusInClub')->willReturn(1);
        $runs->expects($this->never())->method('insert');
        $db->expects($this->once())->method('rollBack');

        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $service->export(self::CLUB, null, null, 'kassenwart');
    }

    public function testClosingACollectionLeavesFeesOfALaterCollectionAlone(): void {
        [$service, $runs] = $this->collectingService();
        $runs->method('findInClub')->with(5, self::CLUB)->willReturn($this->sepaRun(5, [10, 11, 12]));
        $runs->method('findNewerInClub')->with(self::CLUB, 5)->willReturn([$this->sepaRun(6, [11])]);
        $this->fees->expects($this->once())->method('moveStatusInClub')
            ->with(self::CLUB, [10, 12], ['collecting'], 'open', $this->anything())->willReturn(2);

        $this->assertSame(2, $service->closeCollection(self::CLUB, 5, false));
    }

    public function testMarkingACollectionPaidOnlyTouchesFeesStillInCollection(): void {
        [$service, $runs] = $this->collectingService();
        $runs->method('findInClub')->willReturn($this->sepaRun(5, [10, 11]));
        $runs->method('findNewerInClub')->willReturn([]);
        $this->fees->expects($this->once())->method('markPaidInClub')
            ->with(self::CLUB, [10, 11], $this->clock->now()->format('Y-m-d H:i:s'), ['collecting'])->willReturn(2);

        $this->assertSame(2, $service->closeCollection(self::CLUB, 5, true));
    }

    /** @dataProvider closings */
    public function testClosingACollectionIsLogged(bool $paid, int $changed, array $expected): void {
        $logged = [];
        $audit = $this->createMock(\OCA\Verein\Service\AuditLogService::class);
        $audit->method('record')->willReturnCallback(function (...$a) use (&$logged): void {
            $logged[] = $a;
        });
        $runs = $this->createMock(\OCA\Verein\Db\SepaRunMapper::class);
        $runs->method('findInClub')->willReturn($this->sepaRun(5, [10, 11]));
        $runs->method('findNewerInClub')->willReturn([]);
        $this->fees->method('markPaidInClub')->willReturn($changed);
        $this->fees->method('moveStatusInClub')->willReturn($changed);

        (new SepaService($this->fees, $this->members, $this->clubs, $this->clubService, runs: $runs, auditLog: $audit))->closeCollection(self::CLUB, 5, $paid);

        $this->assertSame($expected, $logged);
    }

    public static function closings(): array {
        return [
            'paid' => [true, 2, [[self::CLUB, 'fee', 0, 'collection_paid', ['count' => 2]]]],
            'open again' => [false, 1, [[self::CLUB, 'fee', 0, 'collection_reopened', ['count' => 1]]]],
            'nothing left to change' => [true, 0, []],
        ];
    }

    public function testCollectionOfAnotherClubIsNotFound(): void {
        [$service, $runs] = $this->collectingService();
        $runs->method('findInClub')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException(''));

        $this->expectException(\OCA\Verein\Exception\NotFoundException::class);
        $service->closeCollection(self::CLUB, 5, true);
    }

    public function testCollectionsCountOnlyTheirOwnFeesStillInCollection(): void {
        [$service, $runs] = $this->collectingService();
        $runs->method('findByClub')->willReturn([$this->sepaRun(6, [11]), $this->sepaRun(5, [10, 11])]);
        $collecting = [];
        foreach ([10, 11] as $id) {
            $fee = new Fee();
            $fee->setId($id);
            $collecting[] = $fee;
        }
        $this->openFees = $collecting; // findByStatusesInClub(['collecting']) answers from the same list here

        $list = $service->collections(self::CLUB);

        $this->assertSame([6 => 1, 5 => 1], array_column($list, 'stillCollecting', 'id'));
    }
}
