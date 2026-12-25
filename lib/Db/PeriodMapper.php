<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class PeriodMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oc_exp_period', Period::class);
	}

	public function find(int $id): ?Period {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_period')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row ? $this->mapRowToEntity($row) : null;
	}

	public function findByProject(int $projectId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_period')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('is_active', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->orderBy('start_date', 'DESC')
			->addOrderBy('name', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map([$this, 'mapRowToEntity'], $rows);
	}

	public function findAll(array $projectIds = []): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_period')
			->where($qb->expr()->eq('is_active', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->orderBy('start_date', 'DESC');
		if (!empty($projectIds)) {
			$qb->andWhere($qb->expr()->in('project_id', $qb->createNamedParameter($projectIds, IQueryBuilder::PARAM_INT_ARRAY)));
		}
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map([$this, 'mapRowToEntity'], $rows);
	}
}
