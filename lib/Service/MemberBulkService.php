<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Db\Member;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCP\IDBConnection;
use OCP\IL10N;

/**
 * One change for many members at once (#75): set an own field, add to a group, set the fee category.
 *
 * Every member goes through the same service call as a single change (same checks, same audit log entries), all of
 * them in one transaction: either every change is made or none. The preview runs exactly the same way and rolls the
 * transaction back at the end, so it shows what would really happen, member by member. Who may do what is the
 * caller's business (MemberController::bulk()): it passes only members the user reaches and refuses actions or fields
 * the user may not use.
 */
class MemberBulkService {
    public const ACTIONS = ['field', 'group', 'feeRate'];
    /** More than a club's member list is not meant to go through one request. */
    public const MAX_MEMBERS = 5000;

    private IL10N $l;

    public function __construct(
        private MemberService $members,
        private CustomFieldService $customFields,
        private ClubGroupService $groups,
        private IDBConnection $db,
        private \OCA\Verein\Db\FeeRateMapper $feeRates,
        private ?Clock $clock = null,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /**
     * @param int[] $memberIds the selected members; anyone not in the club or not in $reachable is reported as not found
     * @param array{fieldId?: mixed, value?: mixed, onlyEmpty?: bool, groupId?: mixed, joinedOn?: mixed, feeRateId?: mixed} $params
     * @param int[]|null $editableFields own fields the user may change (CustomFieldService::access()), null = all
     * @param int[]|null $reachable members the user may edit (MemberScope::memberIds()), null = the whole club
     * @return array{applied: bool, changed: int, unchanged: int, skipped: int, items: list<array{memberId: int, name: ?string, result: string, reason: ?string}>}
     * @throws ValidationException for a wrong action or parameter (nothing is changed)
     */
    public function run(int $clubId, array $memberIds, string $action, array $params, bool $apply, ?array $editableFields = null, ?array $reachable = null): array {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new ValidationException($this->l->t('Unknown action'));
        }
        $memberIds = array_values(array_unique(array_map('intval', $memberIds)));
        if ($memberIds === []) {
            throw new ValidationException($this->l->t('No members selected'));
        }
        if (count($memberIds) > self::MAX_MEMBERS) {
            throw new ValidationException($this->l->t('Too many members selected'));
        }
        $change = $this->prepare($clubId, $action, $params, $editableFields);
        $byId = [];
        foreach ($this->members->findAll($clubId) as $member) {
            $byId[(int)$member->getId()] = $member;
        }

        $items = [];
        $this->db->beginTransaction();
        try {
            foreach ($memberIds as $id) {
                $member = $byId[$id] ?? null;
                // someone outside the user's groups gets the same answer as a person of another club
                if ($member === null || ($reachable !== null && !in_array($id, $reachable, true))) {
                    $items[] = $this->item($id, null, 'skipped', $this->l->t('Member not found'));
                    continue;
                }
                try {
                    [$result, $reason] = $change($member);
                } catch (ValidationException|NotFoundException $e) {
                    [$result, $reason] = ['skipped', $e->getMessage()];
                }
                $items[] = $this->item($id, $this->name($member), $result, $reason);
            }
            if ($apply) {
                $this->db->commit();
            } else {
                $this->db->rollBack();
            }
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        $count = fn (string $r) => count(array_filter($items, fn (array $i) => $i['result'] === $r));
        return [
            'applied' => $apply,
            'changed' => $count('changed'),
            'unchanged' => $count('unchanged'),
            'skipped' => $count('skipped'),
            'items' => $items,
        ];
    }

    /**
     * Checks the parameters once and returns the change for one member: [result, reason].
     *
     * @return callable(Member): array{0: string, 1: ?string}
     * @throws ValidationException
     */
    private function prepare(int $clubId, string $action, array $params, ?array $editableFields): callable {
        if ($action === 'field') {
            $fieldId = (int)($params['fieldId'] ?? 0);
            $field = null;
            foreach ($this->customFields->fields($clubId) as $f) {
                if ($f->getId() === $fieldId) {
                    $field = $f;
                }
            }
            if ($field === null || ($editableFields !== null && !in_array($fieldId, $editableFields, true))) {
                throw new ValidationException($this->l->t('The own field was not found or you may not change it'));
            }
            // the same check as in the member form; a required field cannot be emptied
            $value = $this->customFields->validateValues($clubId, [$fieldId => $params['value'] ?? null], false, [$fieldId])[$fieldId] ?? null;
            $onlyEmpty = (bool)($params['onlyEmpty'] ?? false);
            return function (Member $member) use ($clubId, $fieldId, $value, $onlyEmpty): array {
                $current = $this->customFields->valuesFor($clubId, (int)$member->getId(), [$fieldId])[$fieldId] ?? null;
                if ($current === $value) {
                    return ['unchanged', null];
                }
                if ($onlyEmpty && $current !== null) {
                    return ['unchanged', $this->l->t('Already filled in')];
                }
                $this->customFields->saveValues($clubId, (int)$member->getId(), [$fieldId => $value]);
                return ['changed', null];
            };
        }

        if ($action === 'group') {
            $groupId = (int)($params['groupId'] ?? 0);
            $found = false;
            foreach ($this->groups->list($clubId) as $group) {
                $found = $found || (int)$group['id'] === $groupId;
            }
            if (!$found) {
                throw new ValidationException($this->l->t('Group not found'));
            }
            $joinedOn = is_string($params['joinedOn'] ?? null) && $params['joinedOn'] !== ''
                ? $params['joinedOn']
                : ($this->clock?->today() ?? date('Y-m-d'));
            $parsed = \DateTime::createFromFormat('!Y-m-d', (string)$joinedOn);
            if ($parsed === false || $parsed->format('Y-m-d') !== $joinedOn) {
                throw new ValidationException($this->l->t('The date joined is missing or invalid'));
            }
            return function (Member $member) use ($clubId, $groupId, $joinedOn): array {
                if ($member->isFormer($joinedOn)) {
                    return ['skipped', $this->l->t('Has left the club')];
                }
                if ($this->groups->isInGroupOn($groupId, (int)$member->getId(), $joinedOn)) {
                    return ['unchanged', $this->l->t('Already in the group')];
                }
                $this->groups->addMember($clubId, $groupId, (int)$member->getId(), $joinedOn);
                return ['changed', null];
            };
        }

        // feeRate: '' or null = none, i.e. the club's default category; the service checks that it is the club's own
        $feeRateId = $params['feeRateId'] ?? '';
        $feeRateId = is_scalar($feeRateId) ? trim((string)$feeRateId) : '';
        if ($feeRateId !== '' && $feeRateId !== '0') {
            $own = array_map(fn ($r) => (string)$r->getId(), $this->feeRates->findByClub($clubId));
            if (!in_array($feeRateId, $own, true)) {
                throw new ValidationException($this->l->t('The fee category was not found'));
            }
        }
        return function (Member $member) use ($clubId, $feeRateId): array {
            return [$this->members->setFeeRate($clubId, (int)$member->getId(), $feeRateId) ? 'changed' : 'unchanged', null];
        };
    }

    private function name(Member $member): string {
        $first = (string)$member->getFirstName();
        return $first !== '' ? $member->getName() . ', ' . $first : (string)$member->getName();
    }

    /** @return array{memberId: int, name: ?string, result: string, reason: ?string} */
    private function item(int $id, ?string $name, string $result, ?string $reason): array {
        return ['memberId' => $id, 'name' => $name, 'result' => $result, 'reason' => $reason];
    }
}
