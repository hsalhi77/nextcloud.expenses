<?php
namespace OCA\Expenses\Repair;

use OCA\Expenses\Db\SettingMapper;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

class CreateExpensesGroupAndFolder implements IRepairStep {
	private IGroupManager $groupManager;
	private IUserSession $userSession;
	private SettingMapper $settingMapper;

	public function __construct(IGroupManager $groupManager, IUserSession $userSession, SettingMapper $settingMapper) {
		$this->groupManager = $groupManager;
		$this->userSession = $userSession;
		$this->settingMapper = $settingMapper;
	}

	public function getName(): string {
		return 'Create Expenses group and group folder';
	}

	public function run(IOutput $output): void {
		$group = $this->groupManager->get('Expenses');
		if (!$group) {
			$this->groupManager->createGroup('Expenses');
			$group = $this->groupManager->get('Expenses');
			$output->info('Created Expenses group');
		} else {
			$output->info('Expenses group already exists');
		}

		$user = $this->userSession->getUser();
		if ($group && $user && !$group->inGroup($user)) {
			$group->addUser($user);
			$output->info('Added current user to Expenses group');
		}

		if (!class_exists(\OCA\GroupFolders\Folder\FolderManager::class)) {
			$output->warning('Group Folders app not available; skipping folder creation');
			return;
		}

		$folderManager = \OC::$server->get(\OCA\GroupFolders\Folder\FolderManager::class);
		$folderId = null;
		foreach ($folderManager->getAllFolders() as $id => $folder) {
			if ($folder->mountPoint === 'Expenses') {
				$folderId = $id;
				break;
			}
		}
		if (!$folderId) {
			$folderId = $folderManager->createFolder('Expenses');
			$output->info('Created Expenses group folder');
		} else {
			$output->info('Expenses group folder already exists');
		}

		// addApplicableGroup() is a blind insert — only add the mapping when it
		// doesn't exist yet, so re-running the repair step on upgrade never
		// throws a duplicate-key error on group_folders_groups.
		$alreadyMapped = $folderManager->getFoldersForGroups(['Expenses'], $folderId);
		if (count($alreadyMapped) === 0) {
			$folderManager->addApplicableGroup($folderId, 'Expenses');
			$output->info('Added Expenses group to the Expenses group folder');
		} else {
			$output->info('Expenses group already mapped to the Expenses group folder');
		}

		$existing = $this->settingMapper->getValue('groupFolderId');
		if (!$existing) {
			$this->settingMapper->setValue('groupFolderId', (string)$folderId);
			$output->info('Saved groupFolderId setting');
		}
	}
}