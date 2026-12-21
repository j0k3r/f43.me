<?php

namespace App\Repository;

use App\Entity\Log;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Log>
 */
class LogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Log::class);
    }

    /**
     * Find all logs ordered by id desc.
     *
     * @param int|null $limit Items to retrieve
     */
    public function findAllOrderedById(?int $limit = null): array
    {
        $q = $this->createQueryBuilder('l')
            ->select('l, f')
            ->leftJoin('l.feed', 'f')
            ->orderBy('l.id', \SortDirection::Descending);

        if (null !== $limit) {
            $q->setMaxResults($limit);
        }

        return $q->getQuery()->getArrayResult();
    }

    /**
     * Find all logs for a given Feed id.
     *
     * @param int $feedId Feed id
     *
     * @return array<Log>
     */
    public function findByFeedId(int $feedId)
    {
        return $this->getItemsByFeedIdQuery($feedId)
            ->execute();
    }

    /**
     * Retrieve the last log for a given Feed id.
     *
     * @param int $feedId Feed id
     *
     * @return array|object|null
     */
    public function findLastItemByFeedId(int $feedId)
    {
        return $this->getItemsByFeedIdQuery($feedId, 1)
            ->getOneOrNullResult();
    }

    /**
     * Return an array of total items fetched per day:.
     *
     *   array (
     *     '8/6/2013' => 43,
     *     '9/6/2013' => 60,
     *     '11/6/2013' => 55,
     *   )
     *
     * @param int $limit Limit of results to show in the dashboard chart
     *
     * @return array<string, int>
     */
    public function findStatsForLastDays(int $limit = 20): array
    {
        $res = $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->select('DATE(l.created_at) AS date, SUM(l.items_number) AS total')
            ->from('log', 'l')
            ->groupBy('date')
            ->orderBy('date', 'desc')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchAllAssociative();

        krsort($res);

        $results = [];
        foreach ($res as $result) {
            [$year, $month, $day] = explode('-', $result['date']);
            $results[$day . '/' . $month . '/' . $year] = (int) $result['total'];
        }

        return $results;
    }

    /**
     * Remove all logs associated to the given Feed id.
     *
     * @param int $feedId Feed id
     *
     * @return int
     */
    public function deleteAllByFeedId(int $feedId)
    {
        return $this->getEntityManager()
            ->createQuery("DELETE FROM App\Entity\Log l WHERE l.feed = :feedId")
            ->setParameter('feedId', $feedId)
            ->execute();
    }

    /**
     * Count all feed logs by feed id.
     *
     * @param int $feedId Feed id
     *
     * @return int Number of items
     */
    public function countByFeedId(int $feedId)
    {
        return (int) $this->createQueryBuilder('l')
            ->select('count(l.id)')
            ->leftJoin('l.feed', 'f')
            ->where('f.id = :feedId')->setParameter('feedId', $feedId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Get the base query to fetch items.
     *
     * @param int      $feedId Feed id
     * @param int|null $limit  Number of items to return
     * @param int|null $skip   Item to skip before applying the limit
     *
     * @return Query
     */
    private function getItemsByFeedIdQuery(int $feedId, ?int $limit = null, ?int $skip = null)
    {
        $q = $this->createQueryBuilder('l')
            ->select('l, f')
            ->leftJoin('l.feed', 'f')
            ->where('f.id = :feedId')->setParameter('feedId', $feedId)
            ->orderBy('l.id', \SortDirection::Descending);

        if (null !== $limit) {
            $q->setMaxResults($limit);
        }

        if (null !== $skip) {
            $q->setFirstResult($skip);
        }

        return $q->getQuery();
    }
}
