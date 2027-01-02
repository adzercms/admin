<?php

declare(strict_types=1);

namespace AdzerCMS\Admin\Controller;

use AdzerCMS\Contracts\Ui\Area;
use AdzerCMS\Core\Account\Role;
use AdzerCMS\Core\Entity\User;
use AdzerCMS\Core\Ui\MenuBoard;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// ACMS-UI-0319
#[IsGranted(Role::ADMIN)]
final class SectionsController extends AbstractController
{
    #[Route('/admin/sections', name: 'admin_sections', methods: ['GET', 'POST'])]
    public function board(#[CurrentUser] User $user, Request $request, MenuBoard $board): Response
    {
        if ($request->isMethod('POST')) {
            $board->pin($user, $request->request->all('pinned'), ...Area::cases());

            return $this->redirectToRoute('admin_sections', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('@Theme/sections.html.twig', ['boards' => $board->of(...Area::cases()), 'action' => $this->generateUrl('admin_sections')]);
    }
}
