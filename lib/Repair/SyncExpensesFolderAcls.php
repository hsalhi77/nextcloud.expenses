<?php
namespace OCA\Expenses\Repair;

use OCA\Expenses\Db\ProjectMapper;
use OCA\Expenses\Service\FolderAclService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

class SyncExpensesFolderAcls implements IRepairStep {
	private ProjectMapper $projectMapper;
	private FolderAclService $folderAclService;

	public function __construct(ProjectMapper $projectMapper, FolderAclService $folderAclService) {
		$this->projectMapper = $projectMapper;
		$this->folderAclService = $folderAclService;
	}

	public function getName(): string {
		return 'Sync per-project folder ACLs in the Expenses group folder';
	}

	public function run(IOutput $output): void {
		foreach ($this->projectMapper->findAll() as $project) {
			$this->folderAclService->syncForProject($project);
			$output->info('Synced folder ACLs for project: ' . $project->getName());
		}
	}
}
