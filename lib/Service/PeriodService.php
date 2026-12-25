<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\InvoiceMapper;
use OCA\Expenses\Db\Period;
use OCA\Expenses\Db\PeriodMapper;
use OCA\Expenses\Db\ProjectMapper;

class PeriodService {
	private PeriodMapper $mapper;
	private ProjectMapper $projectMapper;
	private InvoiceMapper $invoiceMapper;
	private PermissionService $permissionService;
	private FileStorageService $fileStorageService;

	public function __construct(PeriodMapper $mapper, ProjectMapper $projectMapper, InvoiceMapper $invoiceMapper, PermissionService $permissionService, FileStorageService $fileStorageService) {
		$this->mapper = $mapper;
		$this->projectMapper = $projectMapper;
		$this->invoiceMapper = $invoiceMapper;
		$this->permissionService = $permissionService;
		$this->fileStorageService = $fileStorageService;
	}

	private function checkAccess(int $projectId, string $userId): void {
		if (!$this->permissionService->canAccessProject($projectId, $userId)) {
			throw new \RuntimeException('Access denied');
		}
	}

	public function listByProject(int $projectId, string $userId): array {
		$this->checkAccess($projectId, $userId);
		return $this->mapper->findByProject($projectId);
	}

	public function listForUser(string $userId): array {
		if ($this->permissionService->isAdmin($userId)) {
			return $this->mapper->findAll();
		}
		$all = $this->projectMapper->findAll();
		$projectIds = array_values(array_map(fn($p) => $p->getId(), array_filter($all, function ($project) use ($userId) {
			return $project->getOwnerUid() === $userId
				|| $this->permissionService->canAccessProject($project->getId(), $userId);
		})));
		return empty($projectIds) ? [] : $this->mapper->findAll($projectIds);
	}

	public function get(int $id, string $userId): ?Period {
		$period = $this->mapper->find($id);
		if (!$period) {
			return null;
		}
		$this->checkAccess($period->getProjectId(), $userId);
		return $period;
	}

	public function create(int $projectId, array $data, string $userId): Period {
		$this->checkAccess($projectId, $userId);
		$period = new Period();
		$period->setProjectId($projectId);
		$period->setName($data['name']);
		$period->setStartDate($this->parseDate($data['startDate'] ?? null));
		$period->setEndDate($this->parseDate($data['endDate'] ?? null));
		$period->setIsActive(1);
		return $this->mapper->insert($period);
	}

	public function update(int $id, array $data, string $userId): Period {
		$period = $this->mapper->find($id);
		if (!$period) {
			throw new \RuntimeException('Period not found');
		}
		$this->checkAccess($period->getProjectId(), $userId);
		if (isset($data['name'])) $period->setName($data['name']);
		if (array_key_exists('startDate', $data)) $period->setStartDate($this->parseDate($data['startDate']));
		if (array_key_exists('endDate', $data)) $period->setEndDate($this->parseDate($data['endDate']));
		return $this->mapper->update($period);
	}

	public function delete(int $id, string $userId): void {
		$period = $this->mapper->find($id);
		if (!$period) {
			throw new \RuntimeException('Period not found');
		}
		$this->checkAccess($period->getProjectId(), $userId);
		$project = $this->projectMapper->find($period->getProjectId());

		$invoices = $this->invoiceMapper->findByProject($period->getProjectId(), $period->getId());
		foreach ($invoices as $invoice) {
			$fileId = $invoice->getFileId();
			if ($fileId) {
				$this->fileStorageService->deleteInvoiceFile($fileId);
			}
			$invoice->setIsActive(0);
			$invoice->setUpdated(new \DateTime());
			$this->invoiceMapper->update($invoice);
		}

		if ($project) {
			$this->fileStorageService->deletePeriodFolder($project, $period);
		}

		$period->setIsActive(0);
		$this->mapper->update($period);
	}

	private function parseDate(?string $value): ?\DateTime {
		return $value ? new \DateTime($value) : null;
	}
}
