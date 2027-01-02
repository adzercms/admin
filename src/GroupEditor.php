<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\MenuPlace;
use AdzerCMS\Core\Account\GroupPolicy;
use AdzerCMS\Core\Account\SectionRight;
use AdzerCMS\Core\Entity\UserGroup;
use AdzerCMS\Core\Repository\UserGroupRepository;
use AdzerCMS\Core\Ui\GuardedSave;
use AdzerCMS\Core\Ui\MenuPlaces;
use AdzerCMS\Core\Ui\Menus;
use AdzerCMS\Core\Ui\StaleGuard;
use AdzerCMS\Core\Ui\Stored;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\InputBag;

use function Symfony\Component\Translation\t;

// ACMS-CORE-1409
final readonly class GroupEditor
{
    public const NAME = 'name';
    public const NOTE = 'note';
    public const POLICY = 'policy';
    public const RIGHTS = 'rights';
    private const GROUPS = 'user_group';

    public function __construct(
        private Menus $menus,
        private MenuPlaces $places,
        private UserGroupRepository $groups,
        private EntityManagerInterface $em,
        private GuardedSave $saves,
    ) {
    }

    // ACMS-CORE-1411
    /** @return list<array{item: MenuItem, hidden: bool}> */
    public function sections(): array
    {
        $items = array_column(array_merge(...array_column($this->menus->whole(Area::Cabinet), 'items')), 'item');

        return array_map(
            fn (MenuItem $item): array => ['item' => $item, 'hidden' => MenuPlace::Hidden === $this->places->of(Area::Cabinet, $item)],
            array_values(array_filter($items, static fn (MenuItem $item): bool => !$item->required)),
        );
    }

    public function stored(?UserGroup $group): Stored
    {
        return null === $group
            ? new Stored(self::GROUPS, [])
            : new Stored(self::GROUPS.'/'.$group->getId(), [$group->getName(), $group->getNote(), $group->getPolicy(), $group->getRights()]);
    }

    /**
     * @param InputBag<bool|float|int|string> $input
     *
     * @return UserGroup|array<string, Refusal> refusals by the fields of the form
     */
    public function save(?UserGroup $group, InputBag $input): UserGroup|array
    {
        return StaleGuard::fields($this->saves->named(self::GROUPS, function () use ($group): Stored {
            if (null !== $group) {
                $this->em->refresh($group);
            }

            return $this->stored($group);
        }, fn (): UserGroup|array => $this->apply($group, $input)));
    }

    /**
     * @param InputBag<bool|float|int|string> $input
     *
     * @return UserGroup|array<string, Refusal>
     */
    private function apply(?UserGroup $group, InputBag $input): UserGroup|array
    {
        $entered = new UserGroup($input->getString(self::NAME));
        $holder = $this->groups->named($entered->getName());
        $refusal = match (true) {
            '' === $entered->getName() => t('admin.group.unnamed'),
            null !== $holder && $holder !== $group => t('admin.group.taken'),
            default => null,
        };
        if (null !== $refusal) {
            return [self::NAME => new Refusal($refusal)];
        }

        $group = ($group ?? $entered)
            ->rename($entered->getName())
            ->setNote($input->getString(self::NOTE))
            ->setPolicy($input->getEnum(self::POLICY, GroupPolicy::class, GroupPolicy::Common));
        $rights = $input->all(self::RIGHTS);
        foreach ($this->sections() as ['item' => $item]) {
            $right = $rights[$item->route] ?? null;
            if (\is_string($right)) {
                $group->setRight($item->route, SectionRight::tryFrom($right) ?? SectionRight::Inherited);
            }
        }
        $this->em->persist($group);

        return $group;
    }
}
