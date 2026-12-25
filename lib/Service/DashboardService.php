<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\PeriodMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class DashboardService {
	private ProjectService $projectService;
	private InvoiceService $invoiceService;
	private PermissionService $permissionService;
	private PeriodMapper $periodMapper;
	private IDBConnection $db;

	public function __construct(ProjectService $projectService, InvoiceService $invoiceService, PermissionService $permissionService, PeriodMapper $periodMapper, IDBConnection $db) {
		$this->projectService = $projectService;
		$this->invoiceService = $invoiceService;
		$this->permissionService = $permissionService;
		$this->periodMapper = $periodMapper;
		$this->db = $db;
	}

	public function getStats(string $userId): array {
		$projects = $this->projectService->listForUser($userId);

		$projectIds = array_map(fn($p) => $p->getId(), $projects);
		$totals = [];
		if (!empty($projectIds)) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('project_id')
				->selectAlias($qb->func()->count('id'), 'invoice_count')
				->selectAlias($qb->func()->sum($qb->createFunction('COALESCE(total, amount)')), 'total_amount')
				->from('oc_exp_invoice')
				->where($qb->expr()->in('project_id', $qb->createNamedParameter($projectIds, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('is_active', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
				->groupBy('project_id');
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$totals[(int)$row['project_id']] = [
					'invoiceCount' => (int)$row['invoice_count'],
					'totalAmount' => (float)($row['total_amount'] ?? 0),
				];
			}
			$result->closeCursor();
		}

		// Fetch recent periods for the user's projects
		$periodsByProject = [];
		$allPeriodIds = [];
		if (!empty($projectIds)) {
			$periodEntities = $this->periodMapper->findAll($projectIds);
			foreach ($periodEntities as $period) {
				$pid = $period->getProjectId();
				$periodsByProject[$pid][] = [
					'id' => $period->getId(),
					'name' => $period->getName(),
					'startDate' => $period->getStartDate()?->format('Y-m-d'),
					'endDate' => $period->getEndDate()?->format('Y-m-d'),
					'invoiceCount' => 0,
					'totalAmount' => 0,
				];
				$allPeriodIds[] = $period->getId();
			}
			foreach ($periodsByProject as $pid => $periods) {
				$periodsByProject[$pid] = array_slice($periods, 0, 5);
			}
		}

		// Compute invoice totals per period
		$periodTotals = [];
		if (!empty($allPeriodIds)) {
			$periodIdsForTotals = array_slice(array_unique($allPeriodIds), 0, 500);
			$qb = $this->db->getQueryBuilder();
			$qb->select('period_id')
				->selectAlias($qb->func()->count('id'), 'invoice_count')
				->selectAlias($qb->func()->sum($qb->createFunction('COALESCE(total, amount)')), 'total_amount')
				->from('oc_exp_invoice')
				->where($qb->expr()->in('period_id', $qb->createNamedParameter($periodIdsForTotals, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->eq('is_active', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
				->groupBy('period_id');
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$periodTotals[(int)$row['period_id']] = [
					'invoiceCount' => (int)$row['invoice_count'],
					'totalAmount' => (float)($row['total_amount'] ?? 0),
				];
			}
			$result->closeCursor();
		}

		$projectStats = [];
		foreach ($projects as $project) {
			$pid = $project->getId();
			$recentPeriods = $periodsByProject[$pid] ?? [];
			foreach ($recentPeriods as $key => $period) {
				$recentPeriods[$key]['invoiceCount'] = $periodTotals[$period['id']]['invoiceCount'] ?? 0;
				$recentPeriods[$key]['totalAmount'] = $periodTotals[$period['id']]['totalAmount'] ?? 0;
			}
			$projectStats[] = [
				'id' => $pid,
				'name' => $project->getName(),
				'currency' => $project->getCurrency(),
				'invoiceCount' => $totals[$pid]['invoiceCount'] ?? 0,
				'totalAmount' => $totals[$pid]['totalAmount'] ?? 0,
				'recentPeriods' => $recentPeriods,
			];
		}

		$recentInvoices = [];
		if (!empty($projectIds)) {
			$recentInvoices = array_slice($this->invoiceService->listForUser($userId), 0, 5);
		}

		return [
			'projects' => $projectStats,
			'recentInvoices' => $recentInvoices,
		];
	}
}
