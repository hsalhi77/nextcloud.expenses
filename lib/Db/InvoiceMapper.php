<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class InvoiceMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oc_exp_invoice', Invoice::class);
	}

	public function find(int $id): ?Invoice {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_invoice')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		return $row ? $this->mapRowToEntity($row) : null;
	}

	public function findByProject(int $projectId, ?int $periodId = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_invoice')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('is_active', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->orderBy('invoice_date', 'DESC')
			->addOrderBy('created', 'DESC');
		if ($periodId !== null) {
			$qb->andWhere($qb->expr()->eq('period_id', $qb->createNamedParameter($periodId, IQueryBuilder::PARAM_INT)));
		}
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map([$this, 'mapRowToEntity'], $rows);
	}

	public function findAll(array $projectIds = []): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_invoice')
			->where($qb->expr()->eq('is_active', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->orderBy('created', 'DESC');
		if (!empty($projectIds)) {
			$qb->andWhere($qb->expr()->in('project_id', $qb->createNamedParameter($projectIds, IQueryBuilder::PARAM_INT_ARRAY)));
		}
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map([$this, 'mapRowToEntity'], $rows);
	}
}
