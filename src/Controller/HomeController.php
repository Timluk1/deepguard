<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\VulnerabilityRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    private const PAGE_SIZE = 15;

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(Request $request, VulnerabilityRepository $vulnerabilities): Response
    {
        $search = mb_substr(trim($request->query->getString('q')), 0, 120);
        $page = max(1, min($request->query->getInt('page', 1), intdiv(PHP_INT_MAX, self::PAGE_SIZE)));
        $advisories = $vulnerabilities->findPublicAdvisories($search, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE + 1);

        return $this->render('home/index.html.twig', [
            'advisories' => array_slice($advisories, 0, self::PAGE_SIZE),
            'search' => $search,
            'page' => $page,
            'hasNextPage' => \count($advisories) > self::PAGE_SIZE,
        ]);
    }
}
