<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class ProjectMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oc_exp_project', Project::class);
	}

	public function find(int $id): ?Project {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_project')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row ? $this->mapRowToEntity($row) : null;
	}

	public function findAll(array $ids = []): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_project')
			->where($qb->expr()->eq('is_active', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->orderBy('name', 'ASC');
		if (!empty($ids)) {
			$qb->andWhere($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));
		}
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map([$this, 'mapRowToEntity'], $rows);
	}
}
