<?php

declare(strict_types=1);

namespace AdzerCMS\Admin;

use AdzerCMS\Core\Account\Status;
use Symfony\Contracts\Translation\TranslatableInterface;

use function Symfony\Component\Translation\t;

// ACMS-UI-0277
enum UserAct: string
{
    case Serve = 'serve';
    case Stop = 'stop';
    case Archive = 'archive';
    case Drop = 'drop';

    public function status(): ?Status
    {
        return match ($this) {
            self::Serve => Status::Active,
            self::Stop => Status::Stopped,
            self::Archive => Status::Archived,
            self::Drop => null,
        };
    }

    public function label(): TranslatableInterface
    {
        return t(match ($this) {
            self::Serve => 'admin.user.serve',
            self::Stop => 'admin.user.stop',
            self::Archive => 'admin.user.archive',
            self::Drop => 'core.action.drop',
        });
    }

    public function icon(): string
    {
        return match ($this) {
            self::Serve => 'enable',
            self::Stop => 'disable',
            self::Archive => 'archive',
            self::Drop => 'drop',
        };
    }

    // ACMS-UI-0311
    /** @return array{title: string, act: string, agree: TranslatableInterface, warning: string|null, name: string|null}|null */
    public function question(?string $name = null): ?array
    {
        $parts = match ($this) {
            self::Serve => null,
            self::Stop => ['title' => 'admin.user.stop_title', 'act' => 'admin.user.stop_act', 'warning' => null],
            self::Archive => ['title' => 'admin.user.archive_title', 'act' => 'admin.user.archive_act', 'warning' => null],
            self::Drop => ['title' => 'admin.user.drop_title', 'act' => 'admin.user.drop_act', 'warning' => 'admin.user.drop_warning'],
        };

        return null === $parts ? null : $parts + ['agree' => $this->label(), 'name' => $name];
    }
}
