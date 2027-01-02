<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Tests;

use AdzerCMS\Contracts\Ui\MenuIcon;
use AdzerCMS\Contracts\Ui\MenuPlace;
use AdzerCMS\Core\Setting\Language;
use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class MenuWebTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    private const PAGE = '/admin/settings/menu';
    private const ITEM = self::PAGE.'/admin/admin_users';

    private string $instance;
    private string $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin();
        $language = self::service(Language::class);
        $this->instance = $language->instance();
        $this->other = (string) array_key_first(array_diff_key($language->choices(), [$this->instance => true]));
    }

    #[Group('ACMS-UI-0295')]
    #[Group('ACMS-CORE-1049')]
    #[Group('ACMS-US-0004')]
    public function testPageListsTheItemsInTheOrderOfTheMenuByTheirGroups(): void
    {
        $names = static fn (Crawler $items): array => $items->each(static fn (Crawler $item): string => trim($item->text()));
        $page = $this->arrive(self::PAGE);
        self::assertContains(self::phrase('core.setting.page.menu'), $names($page->filter('.subnav-layout .subnav-group a')));

        $menu = $names($page->filter('.sidebar-nav .nav-item-label'));
        self::assertNotSame([], $menu);
        self::assertEqualsCanonicalizing([...$menu, self::phrase('core.menu.sections')], $names($page->filter('#menu tbody td:first-child')), 'the page of all sections of a customer is in the list only');
        $admin = $names($page->filter('.nav-section-admin .nav-item-label'));
        self::assertSame($admin, $names($page->filter('#menu tr[data-record*="/menu/admin/"] td:first-child')));
        self::assertSame($admin, $names($this->arrive(self::PAGE.'?'.http_build_query(['menu_group' => self::phrase('core.menu.admin')]))->filter('#menu tbody td:first-child')));
    }

    #[Group('ACMS-UI-0295')]
    #[Group('ACMS-UI-0307')]
    #[Group('ACMS-UI-0308')]
    #[Group('ACMS-US-0004')]
    public function testAdministratorGivesAnItemItsIconAndItsNameInEachLanguage(): void
    {
        $source = $this->shown();
        self::assertSame([$source[0], ''], [$this->arrive(self::ITEM)->filter(self::field($this->instance))->attr('value'), $this->picked()]);

        $this->edit(self::ITEM, ['icon' => MenuIcon::Star->value, 'name' => [$this->instance => 'Команда', $this->other => 'Crew']]);
        self::assertResponseHeaderSame('HX-Redirect', self::PAGE);
        [$name, $sign] = $this->shown();
        self::assertSame('Команда', $name);
        self::assertNotSame($source[1], $sign);
        $row = $this->arrive(self::PAGE)->filter('#menu tr[data-record="'.self::ITEM.'"]');
        self::assertSame(['Команда', $sign], [trim($row->filter('strong')->text()), $row->filter('svg')->html()]);
        self::assertSame(['Crew', MenuIcon::Star->value], [$this->arrive(self::ITEM)->filter(self::field($this->other))->attr('value'), $this->picked()]);

        $this->edit(self::ITEM, ['icon' => '', 'name' => [$this->instance => '', $this->other => '']]);
        self::assertSame($source, $this->shown(), 'an empty field brings the icon and the name of the module back');
    }

    #[Group('ACMS-UI-0295')]
    #[Group('ACMS-FLOW-0023')]
    #[Group('ACMS-US-0004')]
    public function testRefusedFieldKeepsItsValueAndTheOthersAreSaved(): void
    {
        $opened = $this->openedAt(self::ITEM);
        $this->edit(self::ITEM, ['icon' => MenuIcon::Star->value, 'name' => [$this->instance => 'Команда', $this->other => 'Crew']]);
        $stale = $this->post(self::ITEM, ['icon' => MenuIcon::Heart->value, 'name' => [$this->instance => 'Люди', $this->other => 'People']] + $opened);
        self::assertSame(array_fill(0, 3, self::phrase('core.form.stale')), $this->refusals($stale));
        self::assertSame(['Люди', 'Команда'], [$stale->filter(self::field($this->instance))->attr('value'), $this->shown()[0]]);

        $broken = $this->edit(self::ITEM, ['icon' => 'absent', 'name' => [$this->instance => '{Команда', $this->other => 'Team']]);
        self::assertCount(2, $this->refusals($broken));
        self::assertContains(self::phrase('core.text.broken'), $this->refusals($broken));
        self::assertSame(['Команда', 'Team', MenuIcon::Star->value], [$this->shown()[0], $this->arrive(self::ITEM)->filter(self::field($this->other))->attr('value'), $this->picked()]);

        $this->client->request('GET', self::PAGE.'/admin/absent');
        self::assertResponseStatusCodeSame(404);
    }

    #[Group('ACMS-UI-0316')]
    #[Group('ACMS-UI-0318')]
    #[Group('ACMS-US-0004')]
    #[Group('ACMS-US-0119')]
    public function testSectionHiddenFromCustomersLeavesTheirMenuAndItsAddressLeadsHome(): void
    {
        $section = self::PAGE.'/cabinet/cabinet_sections';
        $customer = $this->record('79990000010');
        $item = static fn (Crawler $page): int => $page->filter('.sidebar-nav a[href="/cabinet/sections"]')->count();
        $row = fn (): string => trim($this->arrive(self::PAGE)->filter('#menu tr[data-record="'.$section.'"] td:last-child')->text());
        self::assertSame(self::phrase('core.menu_place.menu'), $row());

        $this->edit($section, ['place' => MenuPlace::Hidden->value]);
        self::assertResponseHeaderSame('HX-Redirect', self::PAGE);
        self::assertSame(self::phrase('core.menu_place.hidden'), $row());
        $this->client->request('GET', '/cabinet/sections');
        self::assertResponseIsSuccessful('the administrator keeps the section');

        $this->client->loginUser($customer);
        self::assertSame(0, $item($this->arrive('/profile')));
        $this->client->request('GET', '/cabinet/sections');
        self::assertResponseRedirects('/');

        $this->admin('79990000002');
        $this->edit($section, ['place' => MenuPlace::Menu->value]);
        $this->client->loginUser($customer);
        self::assertSame(1, $item($this->arrive('/cabinet/sections')));
        self::assertSame('/cabinet/sections', $this->client->getRequest()->getPathInfo());
    }

    #[Group('ACMS-UI-0321')]
    #[Group('ACMS-US-0004')]
    public function testItemOfTheAdminPanelAndTheProfileAreNotHidden(): void
    {
        foreach ([self::ITEM, self::PAGE.'/cabinet/cabinet_profile'] as $item) {
            self::assertSame([MenuPlace::Menu->value, MenuPlace::Board->value], $this->arrive($item)->filter('select[name="place"] option')->extract(['value']));
            self::assertCount(1, $this->refusals($this->edit($item, ['place' => MenuPlace::Hidden->value])), $item);
        }
        self::assertCount(0, $this->arrive(self::PAGE.'/admin/admin_sections')->filter('select[name="place"]'));
    }

    #[Group('ACMS-UI-0319')]
    #[Group('ACMS-UI-0320')]
    #[Group('ACMS-UI-0317')]
    #[Group('ACMS-US-0119')]
    public function testStarOfASectionChangesTheMenuOfItsReaderOnly(): void
    {
        $users = '/admin/users';
        $shown = fn (): bool => null === $this->arrive('/admin/journal')->filter('.nav-item[href="'.$users.'"]')->attr('hidden');
        $star = fn (string $pinned, string $item = 'admin_users', string $area = 'admin'): Crawler => $this->post('/admin/sections', ['pinned' => [$area => [$item => $pinned]]]);
        $board = $this->arrive('/admin/sections');
        self::assertSame([self::phrase('core.menu.admin'), self::phrase('core.menu.record')], $board->filter('.board-area h2')->each(static fn (Crawler $title): string => trim($title->text())));
        $listed = $board->filter('.board-item')->extract(['href']);
        self::assertContains($users, $listed);
        self::assertContains('/profile', $listed);
        self::assertNotContains('/admin/sections', $listed);
        $block = $board->filter('.board-block')->reduce(static fn (Crawler $part): bool => 0 < $part->filter('a[href="'.$users.'"]')->count());
        self::assertSame(self::phrase('core.menu_block.accounts'), trim($block->filter('h3')->text()));

        $star('0');
        self::assertResponseRedirects('/admin/sections', 303);
        self::assertFalse($shown());
        self::assertSame(['false', '1'], $this->arrive('/admin/sections')->filter('#pin-admin-admin_users')->extract(['aria-pressed', 'value'])[0]);
        self::assertNull($this->arrive($users)->filter('.nav-item[href="'.$users.'"]')->attr('hidden'), 'the opened section stands in the menu');

        $this->admin('79990000002');
        self::assertTrue($shown(), 'another administrator keeps the menu');
        $this->edit(self::ITEM, ['place' => MenuPlace::Board->value]);
        self::assertFalse($shown(), 'a reader without a choice follows the administrator');
        $star('1');
        self::assertTrue($shown());

        $this->client->loginUser($this->record('79990000010'));
        $this->post('/cabinet/sections', ['pinned' => ['cabinet' => ['cabinet_profile' => '0'], 'admin' => ['admin_users' => '1']]]);
        $own = $this->arrive('/cabinet/sections');
        self::assertSame(['false'], $own->filter('.board-pin')->extract(['aria-pressed']));
        self::assertSame(['/profile'], $own->filter('.board-item')->extract(['href']));
    }

    private static function field(string $locale): string
    {
        return \sprintf('input[name="name[%s]"]', $locale);
    }

    private function picked(): string
    {
        $picked = $this->arrive(self::ITEM)->filter('select[name="icon"] option[selected]');

        return 0 === $picked->count() ? '' : (string) $picked->attr('value');
    }

    /** @return list<string> */
    private function refusals(Crawler $form): array
    {
        return $form->filter('.field-refusal')->each(static fn (Crawler $refusal): string => trim($refusal->text()));
    }

    /** @return array{string, string} */
    private function shown(): array
    {
        $item = $this->client->request('GET', '/admin/users')->filter('a.nav-item[href="/admin/users"]');

        return [trim($item->filter('.nav-item-label')->text()), $item->filter('svg')->html()];
    }
}
