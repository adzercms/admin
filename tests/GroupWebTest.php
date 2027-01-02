<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Contracts\Ui\MenuPlace;
use AdzerCMS\Core\Account\GroupPolicy;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Account\SectionRight;
use AdzerCMS\Core\Account\Status;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Entity\UserGroup;
use AdzerCMS\Core\Setting\Settings;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Ui\MenuPlaces;
use AdzerCMS\Core\Ui\Menus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class GroupWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const LIST = '/admin/groups';
    private const SECTION = '/cabinet/sections';
    private const ROUTE = 'cabinet_sections';

    /** @return iterable<string, array{MenuPlace, GroupPolicy, SectionRight, bool}> */
    public static function rights(): iterable
    {
        yield 'as everyone, the section is open' => [MenuPlace::Menu, GroupPolicy::Common, SectionRight::Inherited, true];
        yield 'as everyone, the section is hidden' => [MenuPlace::Hidden, GroupPolicy::Common, SectionRight::Inherited, false];
        yield 'denied to the group' => [MenuPlace::Menu, GroupPolicy::Common, SectionRight::Denied, false];
        yield 'allowed to the group while hidden from everyone' => [MenuPlace::Hidden, GroupPolicy::Common, SectionRight::Allowed, true];
        yield 'everything is denied' => [MenuPlace::Menu, GroupPolicy::Denied, SectionRight::Inherited, false];
        yield 'everything but the section is denied' => [MenuPlace::Menu, GroupPolicy::Denied, SectionRight::Allowed, true];
    }

    #[Group('ACMS-CORE-1410')]
    #[Group('ACMS-CORE-1411')]
    #[Group('ACMS-US-0120')]
    #[DataProvider('rights')]
    public function testCustomerOpensTheSectionsOfTheGroup(MenuPlace $place, GroupPolicy $policy, SectionRight $right, bool $open): void
    {
        $customer = $this->record('79990000010')->setGroup($this->group('Группа', $policy, $right));
        $this->em->flush();
        $this->place($place);
        $this->client->loginUser($customer);

        self::assertCount($open ? 1 : 0, $this->arrive('/profile')->filter('.sidebar-nav a[href="'.self::SECTION.'"]:not([hidden])'));
        $this->client->request('GET', self::SECTION);
        $open ? self::assertResponseIsSuccessful() : self::assertResponseRedirects('/');
        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful('a required page is never closed');
    }

    /** @return iterable<string, array{GroupPolicy, array<string, SectionRight>, string, list<string>, list<string>}> */
    public static function administrators(): iterable
    {
        yield 'a section is denied' => [
            GroupPolicy::Common, ['admin_users' => SectionRight::Denied], '/admin',
            ['/admin', '/admin/journal', '/admin/sections'], ['/admin/users', '/admin/users/new', '/admin/settings', self::LIST],
        ];
        yield 'everything but a section is denied' => [
            GroupPolicy::Denied, ['admin_journal' => SectionRight::Allowed, 'admin_settings' => SectionRight::Allowed], '/admin/journal',
            ['/admin/journal', '/admin/sections'], ['/admin', '/admin/users', '/admin/settings', self::LIST],
        ];
        yield 'everything is denied' => [GroupPolicy::Denied, [], '/admin/sections', ['/admin/sections'], ['/admin', '/admin/journal', '/admin/settings', self::LIST]];
    }

    /**
     * @param array<string, SectionRight> $rights
     * @param list<string>                $open
     * @param list<string>                $closed
     */
    #[Group('ACMS-CORE-1414')]
    #[Group('ACMS-CORE-1415')]
    #[Group('ACMS-CORE-1419')]
    #[Group('ACMS-US-0120')]
    #[DataProvider('administrators')]
    public function testAdministratorOfAGroupOpensItsSectionsOnly(GroupPolicy $policy, array $rights, string $home, array $open, array $closed): void
    {
        $group = (new UserGroup('Помощники', Role::Admin))->setPolicy($policy);
        foreach ($rights as $route => $right) {
            $group->setRight($route, $right);
        }
        $this->em->persist($group);
        $this->admin()->setGroup($group);
        $this->em->flush();

        $page = $this->arrive('/admin/sections');
        self::assertSame($home, $page->filter('.header-logo')->attr('href'));
        $links = $page->filter('.nav-section-admin a, .board-item')->extract(['href']);
        self::assertSame([], array_diff($open, $links));
        self::assertSame([], array_intersect($closed, $links));

        foreach ($open as $path) {
            $this->client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
        foreach ($closed as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects($home, null, $path);
        }
        $this->client->request('GET', '/profile');
        self::assertResponseIsSuccessful('the sections of the account area are not of the group');
    }

    #[Group('ACMS-CORE-1414')]
    #[Group('ACMS-CORE-1421')]
    #[Group('ACMS-US-0120')]
    public function testAdministratorOfAGroupSeesOtherAdministratorsInTheListOnly(): void
    {
        $customer = $this->record('79990000010');
        $colleague = $this->record('79990000011')->setRole(Role::Admin);
        $helper = $this->helper('79990000012');
        $this->client->loginUser($helper);
        $card = static fn (User $user): string => '/admin/users/'.$user->getId();

        $list = $this->arrive('/admin/users');
        self::assertEqualsCanonicalizing([$card($customer), $card($helper)], $list->filter('tbody tr[data-href]')->extract(['data-href']));
        $closed = $list->filter('tbody tr:not([data-href])');
        self::assertSame([1, 0], [$closed->count(), $closed->filter('a, input, button')->count()]);
        self::assertCount(0, $list->filter('[data-record="/admin/users/new"]'), 'without a section of a module a new record is an administrator');

        foreach ([$card($colleague), $card($colleague).'/password', '/admin/users/new'] as $address) {
            $this->client->request('GET', $address);
            '/admin/users/new' === $address ? self::assertResponseStatusCodeSame(404) : self::assertResponseRedirects('/admin', null, $address);
        }
        $password = $this->reread($colleague)->getPassword();
        foreach (['' => ['phone' => '79990000011', 'comment' => 'taken'], '/password' => ['password' => 'given-password'], '/note' => ['note' => 'taken']] as $action => $fields) {
            $this->post($card($colleague).$action, $fields);
            self::assertResponseRedirects('/admin', null, $action);
        }
        $this->post('/admin/users', ['op' => 'stop', 'ids' => [$colleague->getId(), $customer->getId()]]);

        $colleague = $this->reread($colleague);
        self::assertSame([$password, null, null, Status::Active], [$colleague->getPassword(), $colleague->getComment(), $colleague->getNote(), $colleague->getStatus()]);
        self::assertSame(Status::Stopped, $this->reread($customer)->getStatus());
    }

    #[Group('ACMS-CORE-1422')]
    #[Group('ACMS-US-0120')]
    public function testAdministratorOfAGroupEntersACustomerWithTheUsersOpen(): void
    {
        $customer = $this->record('79990000010');

        foreach (['79990000011' => ['admin_users'], '79990000012' => []] as $phone => $closed) {
            $this->client->loginUser($this->helper((string) $phone, ...$closed));
            self::assertCount([] === $closed ? 1 : 0, $this->arrive('/?_switch_user='.$customer->getId())->filter('.account.entered'));
        }
    }

    #[Group('ACMS-CORE-1416')]
    #[Group('ACMS-US-0120')]
    public function testPagesOfUsersHaveNoHistoryForAnAdministratorWithoutTheJournal(): void
    {
        $administrator = $this->admin();
        $history = '/admin/users/'.$this->record('79990000010')->getId().'?tab=history';
        $shown = fn (string $path): int => $this->arrive($path)->filter('a[href="'.$history.'"]')->count();
        $pages = ['/admin/users', strtok($history, '?')];
        self::assertNotContains(0, array_map($shown, $pages));

        $group = (new UserGroup('Помощники', Role::Admin))->setRight('admin_journal', SectionRight::Denied);
        $this->em->persist($group);
        $this->reread($administrator)->setGroup($group);
        $this->em->flush();

        self::assertSame([0, 0], array_map($shown, $pages));
        self::assertCount(1, $this->arrive($history)->filter('input[name="phone"]'), 'the address of the tab opens the profile');
    }

    #[Group('ACMS-CORE-1409')]
    #[Group('ACMS-US-0120')]
    public function testAdministratorMakesAGroupAndGivesItsRights(): void
    {
        $this->admin();
        self::assertCount(1, $this->arrive('/admin/sections')->filter('.board-item[href="'.self::LIST.'"]'));

        $this->edit(self::LIST.'/new', ['name' => ' Без разделов ', 'note' => 'Пробный доступ', 'policy' => GroupPolicy::Common->value]);
        $group = $this->em->getRepository(UserGroup::class)->findOneBy(['name' => 'Без разделов']) ?? self::fail('the group is not made');
        $page = self::LIST.'/'.$group->getId();
        self::assertResponseHeaderSame('HX-Redirect', $page);

        $this->place(MenuPlace::Hidden);
        $form = $this->arrive($page);
        self::assertSame(['rights['.self::ROUTE.']'], $form->filter('select[name^="rights["]')->extract(['name']), 'the required sections are out of the form');
        self::assertCount(1, $form->filter('select[name^="rights["]')->closest('label')?->filter('.tip') ?? [], 'a section hidden from everyone is marked');

        $this->edit($page, ['name' => 'Без разделов', 'note' => '', 'policy' => GroupPolicy::Denied->value, 'rights' => [self::ROUTE => SectionRight::Allowed->value, 'absent' => SectionRight::Denied->value]]);
        self::assertResponseRedirects($page);
        $group = $this->reread($group);
        self::assertSame([null, GroupPolicy::Denied, [self::ROUTE => 'allowed']], [$group->getNote(), $group->getPolicy(), $group->getRights()]);

        foreach (['' => 'admin.group.unnamed', 'Без разделов' => 'admin.group.taken'] as $name => $refusal) {
            $refused = $this->edit(self::LIST.'/new', ['name' => $name, 'note' => '', 'policy' => GroupPolicy::Common->value]);
            self::assertSame([self::phrase($refusal)], $refused->filter('.field-refusal')->each(static fn (Crawler $text): string => trim($text->text())));
        }
        $this->assertStaleFormRefused($page, static fn (string $name): array => ['name' => $name, 'note' => '', 'policy' => GroupPolicy::Common->value], 'name');
    }

    #[Group('ACMS-CORE-1409')]
    #[Group('ACMS-US-0120')]
    #[Group('ACMS-US-0003')]
    public function testUserOfAGroupIsFoundByItAndStaysWithoutItAfterItsRemoval(): void
    {
        $this->admin();
        $group = $this->group('Группа', GroupPolicy::Common, SectionRight::Denied);
        $customer = $this->record('79990000010')->setGroup($group);
        $this->record('79990000011');
        $this->em->flush();
        $listed = fn (): array => $this->arrive('/admin/users?group='.$group->getId())->filter('tr.clickable-row')->extract(['data-href']);

        self::assertSame(['/admin/users/'.$customer->getId()], $listed());
        $row = $this->arrive(self::LIST)->filter('tr.clickable-row');
        self::assertSame('/admin/users?group='.$group->getId(), $row->filter('td a')->attr('href'));
        self::assertSame(self::phrase('admin.group.drop_confirm', ['name' => 'Группа', 'count' => 1]), $row->filter('form')->attr('data-confirm'));

        $this->post(self::LIST.'/'.$group->getId().'/drop');
        self::assertResponseRedirects(self::LIST);
        $this->em->clear();
        self::assertNull($this->em->find(User::class, $customer->getId())?->getGroup());
    }

    private function group(string $name, GroupPolicy $policy, SectionRight $right): UserGroup
    {
        $group = (new UserGroup($name))->setPolicy($policy)->setRight(self::ROUTE, $right);
        $this->em->persist($group);

        return $group;
    }

    private function place(MenuPlace $place): void
    {
        $item = array_find(
            array_column(array_merge(...array_column(self::service(Menus::class)->whole(Area::Cabinet), 'items')), 'item'),
            static fn (object $item): bool => self::ROUTE === $item->route,
        ) ?? self::fail('the section is out of the account area');
        self::service(Settings::class)->save(MenuPlaces::field(Area::Cabinet, $item), $place->value);
        $this->em->flush();
    }
}
