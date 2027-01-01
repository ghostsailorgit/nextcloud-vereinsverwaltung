<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Db\ClubGroup;
use OCA\Verein\Db\ClubGroupMapper;
use OCA\Verein\Db\ClubGroupMemberMapper;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\NextcloudAccessMapper;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Group\ISubAdmin;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Groups of a club connected to a Nextcloud group (docs/ARCHITEKTUR.md, "Verbundene Nextcloud-Gruppen"): one way, and only
 * accounts the app added itself are ever taken out again.
 */
class NextcloudGroupService {
    private const MAX_ID = 64;

    private IL10N $l;

    public function __construct(
        private ClubGroupMapper $clubGroups,
        private ClubGroupMemberMapper $stays,
        private MemberMapper $members,
        private ClubMapper $clubs,
        private NextcloudAccessMapper $access,
        private IGroupManager $groups,
        private IUserManager $users,
        private ISubAdmin $subAdmin,
        private LoggerInterface $logger,
        private ?AuditLogService $auditLog = null,
        ?IL10N $l10n = null,
        private ?Clock $clock = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /** @return array<int, array{id: string, label: string}> the Nextcloud groups this user may connect */
    public function options(string $search, string $uid, bool $isAdmin): array {
        $user = $this->users->get($uid);
        $groups = $isAdmin ? $this->groups->search($search, 50) : ($user === null ? [] : $this->subAdmin->getSubAdminsGroups($user));
        $groups = array_filter($groups, fn (IGroup $g) => $this->usable($g));
        return array_values(array_map(fn (IGroup $g) => ['id' => $g->getGID(), 'label' => $g->getDisplayName()], $groups));
    }

    /**
     * Connects the group, or ends the connection ($ncGroup empty). A club manager can only connect groups they
     * administrate in Nextcloud: a group gives access to whatever is shared with it.
     *
     * @throws ValidationException
     * @throws NotFoundException
     */
    public function connect(int $clubId, int $groupId, string $ncGroup, string $uid, bool $isAdmin): ClubGroup {
        $clubGroup = $this->ownGroup($clubId, $groupId);
        if ($ncGroup === '') {
            return $this->save($clubGroup, null);
        }
        $group = $this->groups->get($ncGroup);
        $user = $this->users->get($uid);
        if ($group === null || !$this->usable($group) || (!$isAdmin && ($user === null || !$this->subAdmin->isSubAdminOfGroup($user, $group)))) {
            throw new ValidationException($this->l->t('This Nextcloud group does not exist or you cannot connect it'));
        }
        return $this->save($clubGroup, $group->getGID());
    }

    /**
     * Creates a Nextcloud group for the group and connects it.
     *
     * @throws ValidationException
     * @throws NotFoundException
     */
    public function connectNew(int $clubId, int $groupId): ClubGroup {
        $clubGroup = $this->ownGroup($clubId, $groupId);
        $base = $this->clubs->find($clubId)->getName() . ' – ' . $clubGroup->getName();
        // createGroup() returns an existing group of that name, which could belong to somebody else
        for ($n = 1, $name = mb_strcut($base, 0, self::MAX_ID); $this->groups->groupExists($name); $name = mb_strcut($base, 0, self::MAX_ID - strlen($suffix)) . $suffix) {
            $suffix = ' ' . ++$n;
        }
        $group = $this->groups->createGroup($name);
        if ($group === null || !$this->usable($group)) {
            throw new ValidationException($this->l->t('Nextcloud could not create the group'));
        }
        return $this->save($clubGroup, $group->getGID());
    }

    /** Name for display, null if the group does not exist (any more). */
    public function displayName(string $ncGroup): ?string {
        return $this->groups->get($ncGroup)?->getDisplayName();
    }

    /** The Nextcloud group is gone: a later one of the same name must not inherit the connection. */
    public function groupDeleted(string $ncGroup): void {
        foreach ($this->clubGroups->findConnected() as $clubGroup) {
            if ($clubGroup->getNcGroup() === $ncGroup) {
                $this->save($clubGroup, null);
            }
        }
        $this->access->forgetGroup($ncGroup);
    }

    /**
     * Brings all connected Nextcloud groups in line with the clubs' groups. Safe to repeat: whatever fails is logged and
     * tried again next time.
     */
    public function sync(): void {
        $connected = $this->clubGroups->findConnected();
        $added = [];
        foreach ($this->access->findAll() as [$ncGroup, $uid]) {
            $added[$ncGroup][$uid] = true;
        }
        if ($connected === [] && $added === []) {
            return;
        }
        $wanted = $this->wanted($connected);
        foreach (array_unique([...array_keys($wanted), ...array_keys($added)]) as $ncGroup) {
            $ncGroup = (string)$ncGroup; // PHP turns keys like "2026" into numbers
            $group = $this->groups->get($ncGroup);
            if ($group === null) {
                $this->access->forgetGroup($ncGroup);
                continue;
            }
            $inGroup = [];
            foreach ($group->getUsers() as $user) {
                $inGroup[$user->getUID()] = $user;
            }
            foreach (array_diff_key($wanted[$ncGroup] ?? [], $inGroup) as $uid => $_) {
                $this->attempt($ncGroup, fn () => $this->add($group, (string)$uid));
            }
            foreach (array_diff_key($added[$ncGroup] ?? [], $wanted[$ncGroup] ?? []) as $uid => $_) {
                $this->attempt($ncGroup, fn () => $this->remove($group, (string)$uid, $inGroup[$uid] ?? null));
            }
        }
    }

    private function add(IGroup $group, string $uid): void {
        $user = $this->users->get($uid);
        if ($user === null) {
            $this->access->remove($group->getGID(), $uid);
            return;
        }
        if ($this->usable($group)) {
            // remembered first: if adding stops half-way, the next run finishes it, and nobody is left in the group unnoticed
            $this->access->add($group->getGID(), $uid);
            $group->addUser($user);
        }
    }

    private function remove(IGroup $group, string $uid, ?IUser $user): void {
        if ($user !== null) {
            $group->removeUser($user);
        }
        $this->access->remove($group->getGID(), $uid);
    }

    private function attempt(string $ncGroup, callable $change): void {
        try {
            $change();
        } catch (\Throwable $e) {
            $this->logger->error('Verein: the Nextcloud group {group} could not be updated', ['app' => 'verein', 'group' => $ncGroup, 'exception' => $e]);
        }
    }

    /**
     * @param ClubGroup[] $connected
     * @return array<string, array<string, true>> Nextcloud group => accounts that belong in it now
     */
    private function wanted(array $connected): array {
        $today = Clock::todayOf($this->clock);
        $ncGroups = [];
        foreach ($connected as $clubGroup) {
            $ncGroups[$clubGroup->getClubId()][$clubGroup->getId()] = $clubGroup->getNcGroup();
        }
        $wanted = [];
        foreach ($ncGroups as $clubId => $byId) {
            $accounts = [];
            foreach ($this->members->findByClub($clubId) as $member) {
                if ((string)$member->getUserId() !== '' && !$member->isFormer($today) && !$member->getDeactivated()) {
                    $accounts[$member->getId()] = $member->getUserId();
                }
            }
            foreach ($this->stays->findByClub($clubId) as $stay) {
                if (isset($byId[$stay->getGroupId()], $accounts[$stay->getMemberId()]) && $stay->getJoinedOn() <= $today && $stay->isCurrent($today)) {
                    $wanted[$byId[$stay->getGroupId()]][$accounts[$stay->getMemberId()]] = true;
                }
            }
        }
        return $wanted;
    }

    private function usable(IGroup $group): bool {
        return $group->getGID() !== 'admin' && $group->canAddUser() && $group->canRemoveUser();
    }

    private function save(ClubGroup $clubGroup, ?string $ncGroup): ClubGroup {
        $before = $clubGroup->getNcGroup();
        $clubGroup->setNcGroup($ncGroup);
        $clubGroup = $this->clubGroups->update($clubGroup);
        if ($before !== $ncGroup) {
            $this->auditLog?->record($clubGroup->getClubId(), 'club_group', $clubGroup->getId(), 'update', ['ncGroup' => ['old' => $before, 'new' => $ncGroup]]);
        }
        return $clubGroup;
    }

    /** @throws NotFoundException if the group is not one of this club's */
    private function ownGroup(int $clubId, int $id): ClubGroup {
        try {
            $group = $this->clubGroups->find($id);
        } catch (DoesNotExistException $e) {
            throw new NotFoundException($this->l->t('Group not found'));
        }
        if ($group->getClubId() !== $clubId) {
            throw new NotFoundException($this->l->t('Group not found'));
        }
        return $group;
    }
}
