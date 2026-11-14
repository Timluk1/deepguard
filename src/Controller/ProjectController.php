<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Project;
use App\Entity\User;
use App\Enum\Ecosystem;
use App\Exception\InvalidLockfileException;
use App\Form\ProjectType;
use App\Security\Voter\ProjectVoter;
use App\Service\ProjectService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/projects')]
#[IsGranted('ROLE_USER')]
final class ProjectController extends AbstractController
{
    #[Route('/new', name: 'app_project_new', methods: ['GET', 'POST'])]
    public function new(Request $request, ProjectService $projectService): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(ProjectType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, description: string|null, ecosystem: Ecosystem} $data */
            $data = $form->getData();
            $lockfile = $form->get('lockfile')->getData();

            if ($lockfile instanceof UploadedFile) {
                try {
                    $project = $projectService->create(
                        $user,
                        $data['name'],
                        $data['description'],
                        $data['ecosystem'],
                        (string) file_get_contents($lockfile->getPathname()),
                    );

                    $this->addFlash('success', 'Проект создан, идёт сканирование');

                    return $this->redirectToRoute('app_project_show', ['id' => $project->getId()]);
                } catch (InvalidLockfileException $e) {
                    $form->get('lockfile')->addError(new FormError($e->getMessage()));
                }
            } else {
                $form->get('lockfile')->addError(new FormError('Загрузите lock-файл.'));
            }
        }

        return $this->render('project/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_project_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ProjectVoter::VIEW, 'project')]
    public function show(#[MapEntity(id: 'id')] Project $project): Response
    {
        return $this->render('project/show.html.twig', [
            'project' => $project,
        ]);
    }
}
