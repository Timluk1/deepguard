<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\VulnerabilityRepository;
use App\Service\AdvisoryMarkdown;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PublicAdvisoryController extends AbstractController
{
    #[Route('/vulnerabilities/{osvId}', name: 'app_advisory_show', requirements: ['osvId' => '[A-Za-z0-9._-]{1,64}'], methods: ['GET'])]
    public function show(string $osvId, VulnerabilityRepository $vulnerabilities, AdvisoryMarkdown $markdown): Response
    {
        $advisory = $vulnerabilities->findPublicAdvisory($osvId);
        if (null === $advisory) {
            throw $this->createNotFoundException();
        }

        $aliases = json_decode($advisory['aliases'], true, flags: \JSON_THROW_ON_ERROR);
        $report = $markdown->render($advisory['details']);
        unset($advisory['aliases'], $advisory['details']);

        return $this->render('advisory/show.html.twig', [
            'advisory' => $advisory,
            'aliases' => $aliases,
            'report' => $report,
        ]);
    }
}
