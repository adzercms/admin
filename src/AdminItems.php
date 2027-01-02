<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Admin\Controller\GroupController;
use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\CabinetEntry;
use AdzerCMS\Contracts\Ui\Menu;
use AdzerCMS\Contracts\Ui\MenuBlock;
use AdzerCMS\Contracts\Ui\MenuItem;
use AdzerCMS\Contracts\Ui\MenuPlace;
use AdzerCMS\Core\Security\ModuleVoter;
use AdzerCMS\Core\Ui\Entries;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

use function Symfony\Component\Translation\t;

final readonly class AdminItems implements Menu
{
    public function __construct(private AuthorizationCheckerInterface $authorization, private Entries $entries)
    {
    }

    public function items(Area $area): array
    {
        return Area::Admin === $area ? [
            new MenuItem('admin_dashboard', t('admin.menu.dashboard'), 0, icon: 'gauge', block: MenuBlock::Panel),
            new MenuItem('admin_users', t('admin.menu.users'), 50, ['admin_user'], icon: 'users', block: MenuBlock::Accounts),
            ...null === $this->entries->url(CabinetEntry::Sections) ? [] : [new MenuItem(GroupController::LIST, t('admin.menu.groups'), 55, [GroupController::RECORD], icon: 'shield', block: MenuBlock::Accounts, place: MenuPlace::Board)],
            ...$this->authorization->isGranted(ModuleVoter::MANAGE) ? [new MenuItem('admin_modules', t('admin.menu.modules'), 900, ['admin_module'], icon: 'blocks', block: MenuBlock::Integration)] : [],
            new MenuItem('admin_references', t('admin.menu.references'), 950, ['admin_reference_'], icon: 'library', block: MenuBlock::Panel),
            new MenuItem('admin_journal', t('admin.menu.journal'), 970, ['admin_journal_'], icon: 'scroll', block: MenuBlock::Journals),
            new MenuItem('admin_settings', t('admin.menu.settings'), 990, ['admin_setting'], icon: 'settings', block: MenuBlock::Panel),
            new MenuItem('admin_sections', t('core.menu.sections'), 999, icon: 'sections'),
        ] : [];
    }
}
