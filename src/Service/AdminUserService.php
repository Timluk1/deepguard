<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;

final class AdminUserService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly Security $security,
    ) {
    }

    /**
     * @return list<User>
     */
    public function search(?string $query): array
    {
        $query = null !== $query ? trim($query) : null;
        $query = '' === $query ? null : $query;

        $this->logger->info('Admin: {admin} listed users', [
            'admin' => $this->adminName(),
            'query' => $query,
        ]);

        return $this->userRepository->search($query);
    }

    public function update(User $user): void
    {
        $this->entityManager->flush();

        $this->logger->info('Admin: {admin} updated user #{userId}', [
            'admin' => $this->adminName(),
            'userId' => $user->getId(),
            'roles' => $user->getRoles(),
            'isVerified' => $user->isVerified(),
            'isBlocked' => $user->isBlocked(),
        ]);
    }

    public function delete(User $user): void
    {
        $userId = $user->getId();
        $email = $user->getEmail();

        $this->entityManager->remove($user);
        $this->entityManager->flush();

        $this->logger->info('Admin: {admin} deleted user #{userId}', [
            'admin' => $this->adminName(),
            'userId' => $userId,
            'email' => $email,
        ]);
    }

    private function adminName(): string
    {
        return $this->security->getUser()?->getUserIdentifier() ?? 'unknown';
    }
}
