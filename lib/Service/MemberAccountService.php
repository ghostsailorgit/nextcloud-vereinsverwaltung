<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\DocumentL10n;
use OCA\Verein\L10n\Greeting;
use OCA\Verein\L10n\SourceL10n;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\Events\GenerateSecurePasswordEvent;
use OCP\Security\ISecureRandom;
use OCP\Security\VerificationToken\IVerificationToken;
use Psr\Log\LoggerInterface;

/**
 * Nextcloud accounts for new members (docs/ARCHITEKTUR.md, "Rechte"): off until a Nextcloud administrator chooses the
 * group the accounts join.
 */
class MemberAccountService {
    /** Added to an account name that is taken; harmless in every language of the app */
    private const WORDS = ['amber', 'aurora', 'bamboo', 'basalt', 'cedar', 'cello', 'citrus', 'cobalt', 'comet', 'coral', 'cosmos', 'delta',
        'fjord', 'galaxy', 'granit', 'horizon', 'indigo', 'jasmin', 'karma', 'koala', 'lagune', 'lotus', 'magnet', 'mango', 'melon', 'meteor',
        'mosaik', 'nektar', 'nova', 'oasis', 'opal', 'orbit', 'panda', 'planet', 'polar', 'prisma', 'quartz', 'radar', 'robin', 'rubin',
        'safari', 'safran', 'saturn', 'sierra', 'tango', 'topas', 'tulip', 'vanilla', 'violet', 'zenit'];

    private IL10N $l;
    private IL10N $doc;

    public function __construct(
        private ClubMapper $clubs,
        private MemberService $members,
        private IUserManager $users,
        private IGroupManager $groups,
        private ClubMailer $mail,
        private ISecureRandom $random,
        private IVerificationToken $token,
        private IURLGenerator $url,
        private IConfig $config,
        private IEventDispatcher $events,
        private LoggerInterface $logger,
        private ?AuditLogService $auditLog = null,
        ?IL10N $l10n = null,
        ?DocumentL10n $documentL10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
        $this->doc = $documentL10n?->get() ?? $this->l;
    }

    /**
     * The group new accounts join, empty = no accounts. The caller makes sure only Nextcloud administrators get here:
     * a group can carry rights.
     *
     * @throws ValidationException
     */
    public function setGroup(int $clubId, ?string $groupId): Club {
        $groupId = trim((string)$groupId);
        if ($groupId !== '' && $this->group($groupId) === null) {
            throw new ValidationException($this->l->t('This Nextcloud group does not exist or cannot be used for new accounts'));
        }
        $club = $this->clubs->find($clubId);
        $before = $club->getAccountGroup();
        $club->setAccountGroup($groupId === '' ? null : $groupId);
        $club->setUpdatedAt(date('Y-m-d H:i:s'));
        $club = $this->clubs->update($club);
        $this->auditLog?->record($clubId, 'club', $clubId, 'update', ['accountGroup' => ['old' => $before, 'new' => $club->getAccountGroup()]]);
        return $club;
    }

    /**
     * Gives a member who was just added (and saved) their account. Never throws: the member stays, whatever happens here.
     *
     * @param bool $mayLink whether the user may link existing accounts (verein.role.manage)
     * @return array{type: 'success'|'warning', message: string}|null null if the club does not want accounts
     */
    public function provision(int $clubId, Member $member, bool $mayLink): ?array {
        try {
            $club = $this->clubs->find($clubId);
            $groupId = trim((string)$club->getAccountGroup());
            if ($groupId === '' || $member->isFormer()) {
                return null;
            }
            $group = $this->group($groupId);
            if ($group === null) {
                return $this->warning($this->l->t('No Nextcloud account was set up: the group for new accounts cannot be used. Please tell the Nextcloud administrator.'));
            }
            return $this->accountFor($club, $member, $group, $mayLink);
        } catch (\Throwable $e) {
            $this->logger->error('Verein: no account for the new member {id}', ['app' => 'verein', 'id' => $member->getId(), 'exception' => $e]);
            return $this->warning($this->l->t('The Nextcloud account could not be set up. The reason is in the Nextcloud log.'));
        }
    }

    private function accountFor(Club $club, Member $member, IGroup $group, bool $mayLink): array {
        // chosen in the form, which only works with verein.role.manage
        $chosen = $member->getUserId() === null ? null : $this->users->get($member->getUserId());
        if ($chosen !== null) {
            $group->addUser($chosen);
            return $this->linked($chosen);
        }

        $email = trim((string)$member->getEmail());
        if (!$this->mail->isUsable($email)) {
            return $this->warning($this->l->t('No Nextcloud account was created: the member has no usable email address.'));
        }
        $existing = $this->users->getByEmail($email);
        if (count($existing) > 1) {
            return $this->warning($this->l->t('No Nextcloud account was created: several accounts use this email address. Please link the right one in the member form.'));
        }
        if ($existing !== []) {
            $user = array_values($existing)[0];
            if ($this->members->findByLinkedUser($user->getUID()) !== null) {
                return $this->warning($this->l->t('No Nextcloud account was created: the account with this email address already belongs to another person.'));
            }
            if (!$mayLink) {
                return $this->warning($this->l->t('A Nextcloud account with this email address already exists. Someone who may manage roles has to link it in the member form.'));
            }
            $this->members->linkAccount($club->getId(), $member->getId(), $user->getUID());
            $group->addUser($user);
            return $this->linked($user);
        }
        if ($this->config->getSystemValueString('lost_password_link', '') !== '') {
            return $this->warning($this->l->t('No Nextcloud account was created: this Nextcloud does not let people set their password by email.'));
        }
        return $this->create($club, $member, $group, $email);
    }

    private function create(Club $club, Member $member, IGroup $group, string $email): array {
        $user = $this->users->createUser($this->freeUserId($member), $this->password());
        if (!$user instanceof IUser) {
            throw new \RuntimeException('no user backend can create accounts');
        }
        try {
            $user->setDisplayName($member->getFullName());
            $user->setSystemEMailAddress($email);
            $this->members->linkAccount($club->getId(), $member->getId(), $user->getUID());
            $group->addUser($user);
        } catch (\Throwable $e) {
            $user->delete(); // an account nobody knows about
            throw $e;
        }
        $this->auditLog?->record($club->getId(), 'member', $member->getId(), 'account_created');

        $subject = $this->doc->t('Your Nextcloud account – %s', [$club->getName()]);
        // the same token as "Forgot password?" (core's LostController checks it against the account's address)
        $link = $this->url->linkToRouteAbsolute('core.lost.resetform', [
            'userId' => $user->getUID(),
            'token' => $this->token->create($user, 'lostpassword', (string)$user->getEMailAddress()),
        ]);
        $sent = $this->mail->send($club, $email, $member->getFullName(), 'verein.account', $subject, [
            Greeting::of($member, $this->doc),
            $this->doc->t('As a member of %s you now have a Nextcloud account.', [$club->getName()]),
            $this->doc->t('Your account name: %s', [$user->getUID()]),
            ['text' => $this->doc->t('Set your password'), 'url' => $link],
            $this->doc->t('The link works for 7 days. After that, use “Forgot password?” on the login page.'),
            $this->doc->t('Kind regards

The board
%s', [$club->getName()]),
        ]);
        return $sent
            ? ['type' => 'success', 'message' => $this->l->t('Nextcloud account %s created. The person gets an email to set a password.', [$user->getUID()])]
            : $this->warning($this->l->t('Nextcloud account %s was created, but the email could not be sent. The person can set a password with “Forgot password?” on the login page.', [$user->getUID()]));
    }

    /** Usable for new accounts; checked again on every use, because a restored backup can bring back an old value. */
    private function group(string $groupId): ?IGroup {
        $group = $groupId === 'admin' ? null : $this->groups->get($groupId);
        return $group?->canAddUser() ? $group : null;
    }

    /** first.last in plain ASCII, or random if Nextcloud is set up that way; with a random word if it is taken */
    private function freeUserId(Member $member): string {
        $name = strtr($member->getFirstName() . ' ' . $member->getName(), ['Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        if (class_exists(\Transliterator::class)) {
            $name = \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($name) ?: $name;
        }
        $base = trim(substr(trim((string)preg_replace('/[^a-z0-9]+/', '.', strtolower($name)), '.'), 0, 48), '.') ?: 'member';
        // Nextcloud's own setting for new accounts: other users can see account names
        if (filter_var($this->config->getAppValue('core', 'newUser.generateUserID', 'no'), FILTER_VALIDATE_BOOL)) {
            $base = $this->random->generate(10, ISecureRandom::CHAR_HUMAN_READABLE);
        }
        $words = self::WORDS;
        shuffle($words);
        for ($id = $base, $n = 0; $this->users->userExists($id); $n++) {
            // every word taken: start again with a number behind it (64 characters are the most Nextcloud accepts)
            $round = intdiv($n, count($words));
            $id = $base . '.' . $words[$n % count($words)] . ($round ?: '');
        }
        return $id;
    }

    /** Nobody ever sees it; it only has to satisfy the password policy (as in Nextcloud's own account creation). */
    private function password(): string {
        $event = new GenerateSecurePasswordEvent();
        $this->events->dispatchTyped($event);
        return $event->getPassword() ?? $this->random->generate(20)
            . $this->random->generate(1, ISecureRandom::CHAR_UPPER)
            . $this->random->generate(1, ISecureRandom::CHAR_LOWER)
            . $this->random->generate(1, ISecureRandom::CHAR_DIGITS)
            . $this->random->generate(1, ISecureRandom::CHAR_SYMBOLS);
    }

    /** Names the account: people can enter any address in their Nextcloud profile, so a match may be the wrong person. */
    private function linked(IUser $user): array {
        return ['type' => 'success', 'message' => $this->l->t('Linked to the Nextcloud account %1$s (%2$s). Please check that it belongs to this person.', [$user->getUID(), $user->getDisplayName()])];
    }

    private function warning(string $message): array {
        return ['type' => 'warning', 'message' => $message];
    }
}
