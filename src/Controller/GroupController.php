<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Admin\GroupEditor;
use AdzerCMS\Contracts\Refusal;
use AdzerCMS\Core\Account\GroupPolicy;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\UserGroup;
use AdzerCMS\Core\Repository\UserGroupRepository;
use AdzerCMS\Core\Ui\Column;
use AdzerCMS\Core\Ui\Filter;
use AdzerCMS\Core\Ui\Fragment;
use AdzerCMS\Core\Ui\Table;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

// ACMS-CORE-1409
#[Route('/admin/groups')]
#[IsGranted(Role::ADMIN)]
final class GroupController extends AbstractController
{
    public const LIST = 'admin_groups';
    public const RECORD = 'admin_group';

    public function __construct(private readonly UserGroupRepository $groups, private readonly GroupEditor $editor)
    {
    }

    #[Route('', name: self::LIST, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $table = Table::of($request, self::LIST, [
            Column::of('name', t('admin.group.name'), 'g.name'),
            Column::of('policy', t('admin.group.policy'), 'g.policy'),
            Column::of('users', t('admin.group.users'), 'users'),
            Column::plain('actions'),
        ], 'name', filters: [
            Filter::cases('policy', t('admin.group.policy'), GroupPolicy::cases())->on('g.policy'),
        ], creation: [['route' => 'admin_group_new', 'params' => [], 'label' => t('admin.group.add')]]);

        return $this->render($request->headers->has('HX-Request') ? '@Admin/admin/_groups.html.twig' : '@Admin/admin/groups.html.twig', [
            'table' => $table,
            'rows' => $this->groups->listing($table),
        ]);
    }

    #[Route('/new', name: 'admin_group_new', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        $saved = $request->isMethod('POST') ? $this->editor->save(null, $request->request) : [];

        return $saved instanceof UserGroup
            ? Fragment::go($this->generateUrl(self::RECORD, ['id' => $saved->getId()]))
            : $this->render('@Admin/admin/_group_new.html.twig', $this->form(null, $request, $saved));
    }

    #[Route('/{id}', name: self::RECORD, requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(UserGroup $group, Request $request): Response
    {
        $saved = $request->isMethod('POST') ? $this->editor->save($group, $request->request) : [];

        if ($saved instanceof UserGroup) {
            $this->addFlash('success', t('admin.group.saved'));

            return $this->redirectToRoute(self::RECORD, ['id' => $saved->getId()]);
        }

        return $this->render('@Admin/admin/group.html.twig', $this->form($group, $request, $saved) + [
            'users' => $this->groups->users($group),
            'sections' => $this->editor->sections(),
        ], new Response(status: [] === $saved ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    #[Route('/{id}/drop', name: 'admin_group_drop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function drop(UserGroup $group, EntityManagerInterface $em): Response
    {
        $em->remove($group);
        $em->flush();
        $this->addFlash('success', t('admin.group.dropped', ['name' => $group->getName()]));

        return $this->redirectToRoute(self::LIST);
    }

    /**
     * @param array<string, Refusal> $refusals
     *
     * @return array<string, mixed>
     */
    private function form(?UserGroup $group, Request $request, array $refusals): array
    {
        return ['group' => $group, 'input' => $request->request->all(), 'stored' => $this->editor->stored($group), 'refusals' => $refusals];
    }
}
