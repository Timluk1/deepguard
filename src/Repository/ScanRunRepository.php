<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Project;
use App\Entity\ScanRun;
use App\Enum\ScanStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ScanRun>
 */
class ScanRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ScanRun::class);
    }

    /**
     * Последний успешно завершённый скан проекта, кроме текущего.
     */
    public function findPreviousFinished(Project $project, ScanRun $current): ?ScanRun
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.project = :project')
            ->andWhere('s.status = :status')
            ->setParameter('project', $project)
            ->setParameter('status', ScanStatus::Done)
            ->orderBy('s.startedAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->setMaxResults(1);

        if (null !== $current->getId()) {
            $qb->andWhere('s.id <> :current')
                ->setParameter('current', $current->getId());
        }

        /** @var ScanRun|null $result */
        $result = $qb->getQuery()->getOneOrNullResult();

        return $result;
    }
}
