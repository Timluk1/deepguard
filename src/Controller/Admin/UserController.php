<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Form\Admin\UserAdminType;
use App\Service\AdminUserService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/users')]
#[IsGranted('ROLE_ADMIN')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly AdminUserService $adminUserService,
    ) {
    }

    #[Route('', name: 'admin_user_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $query = $request->query->getString('q');

        return $this->render('admin/user/index.html.twig', [
            'users' => $this->adminUserService->search($query),
            'query' => $query,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, #[MapEntity(id: 'id')] User $user): Response
    {
        $form = $this->createForm(UserAdminType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->adminUserService->update($user);
            $this->addFlash('success', sprintf('Пользователь %s обновлён.', (string) $user->getEmail()));

            return $this->redirectToRoute('admin_user_index');
        }

        return $this->render('admin/user/edit.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, #[MapEntity(id: 'id')] User $user): Response
    {
        if (!$this->isCsrfTokenValid('delete-user'.$user->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Недействительный CSRF-токен. Попробуйте ещё раз.');

            return $this->redirectToRoute('admin_user_index');
        }

        $email = (string) $user->getEmail();
        $this->adminUserService->delete($user);
        $this->addFlash('success', sprintf('Пользователь %s удалён.', $email));

        return $this->redirectToRoute('admin_user_index');
    }
}
