<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tournament;
use App\Entity\TournamentMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentMessage>
 */
class TournamentMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentMessage::class);
    }

    /**
     * Messages of a tournament, most recent first.
     *
     * @return TournamentMessage[]
     */
    public function findByTournament(Tournament $tournament): array
    {
        return $this->createQueryBuilder('m')
            ->leftJoin('m.sender', 's')
            ->addSelect('s')
            ->where('m.tournament = :tournament')
            ->setParameter('tournament', $tournament)
            ->orderBy('m.sentAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countSince(Tournament $tournament, \DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.tournament = :tournament')
            ->andWhere('m.sentAt > :since')
            ->setParameter('tournament', $tournament)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
