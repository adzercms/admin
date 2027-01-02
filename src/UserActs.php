<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Account\UserRemoval;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Repository\UserGroupRepository;
use AdzerCMS\Core\Security\UserVoter;
use AdzerCMS\Core\Ui\Entries;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\StaticMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

// ACMS-UI-0277
final readonly class UserActs
{
    // ACMS-UI-0322
    public const GROUP = 'group-';

    public function __construct(
        private UserRemoval $removal,
        private UserGroupRepository $groups,
        private Entries $entries,
        private EntityManagerInterface $em,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @param array<int, string> $groups the names by the id
     *
     * @return list<array<string, mixed>>
     */
    public function tools(bool $archive, array $groups): array
    {
        $edit = ['act' => 'edit', 'label' => 'core.action.edit', 'icon' => 'edit'];
        $acts = array_map(
            static fn (UserAct $act): array => ['act' => $act->value, 'label' => $act->label(), 'icon' => $act->icon(), 'many' => true, 'confirm' => $act->question()],
            $archive ? [UserAct::Serve, UserAct::Drop] : UserAct::cases(),
        );
        if ($archive) {
            return [$edit, ...$acts];
        }

        $choices = array_map(static fn (string $name): TranslatableInterface => new StaticMessage($name), $groups);

        return [
            $edit,
            ...$acts,
            ...[] === $groups ? [] : [['act' => 'group', 'label' => 'core.user.group', 'icon' => 'users', 'items' => [
                self::choice(0, t('admin.user.no_group')),
                ...array_map(self::choice(...), array_keys($choices), array_values($choices)),
            ]]],
            ...null === $this->entries->entrance() ? [] : [['act' => 'enter', 'label' => 'admin.user.switch', 'icon' => 'return', 'named' => true]],
        ];
    }

    /** @return array<int, ?Refusal>|null by the id of the user acted on, nothing of an unknown act */
    public function apply(string $op, User $operator, User ...$users): ?array
    {
        $act = UserAct::tryFrom($op);
        $status = $act?->status();
        $users = array_values(array_filter($users, fn (User $user): bool => $this->authorization->isGranted(UserVoter::EDIT, $user)));

        return match (true) {
            UserAct::Drop === $act => $this->drop($operator, ...$users),
            null !== $status => $this->serve($status, $operator, ...$users),
            str_starts_with($op, self::GROUP) => $this->regroup((int) substr($op, \strlen(self::GROUP)), ...$users),
            default => null,
        };
    }

    public static function done(string $op, int $count, string $login): TranslatableInterface
    {
        return t(match (UserAct::tryFrom($op)) {
            UserAct::Serve => 'admin.user.served',
            UserAct::Stop => 'admin.user.stopped',
            UserAct::Archive => 'admin.user.archived',
            UserAct::Drop => 'admin.user.removed',
            null => 'admin.user.grouped',
        }, ['count' => $count, 'login' => $login]);
    }

    /** @return array<int, ?Refusal> */
    private function drop(User $operator, User ...$users): array
    {
        $kept = $this->removal->refusals($operator, ...$users);
        $outcomes = [];

        foreach ($users as $user) {
            $id = (int) $user->getId();
            if (!isset($kept[$id])) {
                $outcomes[$id] = $this->removal->remove($user);
            } elseif (1 === \count($users)) {
                $outcomes[$id] = $kept[$id];
            }
        }

        return $outcomes;
    }

    /** @return array<int, null> */
    private function serve(Status $status, User $operator, User ...$users): array
    {
        $outcomes = [];

        foreach ($users as $user) {
            if ($user !== $operator && $status !== $user->getStatus()) {
                $this->removal->serve($user, $status);
                $outcomes[(int) $user->getId()] = null;
            }
        }

        return $outcomes;
    }

    /** @return array<int, null>|null */
    private function regroup(int $id, User ...$users): ?array
    {
        $group = 0 === $id ? null : $this->groups->find($id);
        if (0 !== $id && null === $group) {
            return null;
        }
        $outcomes = [];

        foreach ($users as $user) {
            if (Role::Admin !== $user->getRole() && $group !== $user->getGroup()) {
                $user->setGroup($group);
                $outcomes[(int) $user->getId()] = null;
            }
        }
        $this->em->flush();

        return $outcomes;
    }

    /** @return array<string, mixed> */
    private static function choice(int $id, TranslatableInterface $label): array
    {
        return ['act' => self::GROUP.$id, 'label' => $label, 'icon' => 'users', 'named' => true, 'many' => true];
    }
}
