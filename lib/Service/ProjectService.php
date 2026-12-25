<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\InvoiceMapper;
use OCA\Expenses\Db\PeriodMapper;
use OCA\Expenses\Db\Project;
use OCA\Expenses\Db\ProjectMapper;

class ProjectService {
	private ProjectMapper $mapper;
	private PeriodMapper $periodMapper;
	private InvoiceMapper $invoiceMapper;
	private PermissionService $permissionService;
	private FileStorageService $fileStorageService;
	private FolderAclService $folderAclService;

	public function __construct(ProjectMapper $mapper, PeriodMapper $periodMapper, InvoiceMapper $invoiceMapper, PermissionService $permissionService, FileStorageService $fileStorageService, FolderAclService $folderAclService) {
		$this->mapper = $mapper;
		$this->periodMapper = $periodMapper;
		$this->invoiceMapper = $invoiceMapper;
		$this->permissionService = $permissionService;
		$this->fileStorageService = $fileStorageService;
		$this->folderAclService = $folderAclService;
	}

	public function listForUser(string $userId): array {
		$all = $this->mapper->findAll();
		if ($this->permissionService->isAdmin($userId)) {
			return $all;
		}
		if ($this->permissionService->isExpensesUser($userId)) {
			// TODO: optimize with a single joined query
			return array_values(array_filter($all, function (Project $project) use ($userId) {
				return $project->getOwnerUid() === $userId || $this->permissionService->canAccessProject($project->getId(), $userId);
			}));
		}
		// Non-Expenses users can still see projects they own
		return array_values(array_filter($all, function (Project $project) use ($userId) {
			return $project->getOwnerUid() === $userId;
		}));
	}

	public function get(int $id, string $userId): ?Project {
		$project = $this->mapper->find($id);
		if (!$project) {
			return null;
		}
		if (!$this->permissionService->canAccessProject($id, $userId)) {
			throw new \RuntimeException('Access denied');
		}
		return $project;
	}

	public function create(array $data, string $ownerUid): Project {
		$project = new Project();
		$project->setName($data['name']);
		$project->setDescription($data['description'] ?? '');
		$project->setBudget($data['budget'] ?? null);
		$project->setCurrency($data['currency'] ?? 'USD');
		$project->setPaymentModes($data['paymentModes'] ?? []);
		$project->setOwnerUid($ownerUid);
		$project->setIsActive(1);
		$project->setCreated(new \DateTime());
		$project->setUpdated(new \DateTime());
		$project = $this->mapper->insert($project);
		$this->folderAclService->syncForProject($project);
		return $project;
	}

	public function update(int $id, array $data, string $userId): Project {
		$project = $this->get($id, $userId);
		if (!$project) {
			throw new \RuntimeException('Project not found');
		}
		if (!$this->permissionService->canManageProject($project, $userId)) {
			throw new \RuntimeException('Access denied');
		}
		if (isset($data['name'])) $project->setName($data['name']);
		if (array_key_exists('description', $data)) $project->setDescription($data['description']);
		if (array_key_exists('budget', $data)) $project->setBudget($data['budget']);
		if (array_key_exists('currency', $data)) $project->setCurrency($data['currency']);
		if (array_key_exists('paymentModes', $data)) $project->setPaymentModes($data['paymentModes']);
		$project->setUpdated(new \DateTime());
		return $this->mapper->update($project);
	}

	public function delete(int $id, string $userId): void {
		$project = $this->get($id, $userId);
		if (!$project) {
			throw new \RuntimeException('Project not found');
		}
		if (!$this->permissionService->canManageProject($project, $userId)) {
			throw new \RuntimeException('Access denied');
		}

		$this->folderAclService->removeForProject($project);

		$periods = $this->periodMapper->findByProject($id);
		foreach ($periods as $period) {
			$invoices = $this->invoiceMapper->findByProject($id, $period->getId());
			foreach ($invoices as $invoice) {
				$fileId = $invoice->getFileId();
				if ($fileId) {
					$this->fileStorageService->deleteInvoiceFile($fileId);
				}
				$invoice->setIsActive(0);
				$invoice->setUpdated(new \DateTime());
				$this->invoiceMapper->update($invoice);
			}
			$this->fileStorageService->deletePeriodFolder($project, $period);
			$period->setIsActive(0);
			$this->periodMapper->update($period);
		}

		$this->fileStorageService->deleteProjectFolder($project);

		$project->setIsActive(0);
		$project->setUpdated(new \DateTime());
		$this->mapper->update($project);
	}
}
