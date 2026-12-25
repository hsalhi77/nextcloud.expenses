<?php
declare(strict_types=1);

namespace OCA\Expenses\Migration;

use Closure;
use OCA\Expenses\Db\SettingMapper;
use OCP\DB\ISchemaWrapper;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version005Date2026091104 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		return null;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$server = \OC::$server;

		$groupManager = $server->get(IGroupManager::class);
		$group = $groupManager->get('Expenses');
		if (!$group) {
			$groupManager->createGroup('Expenses');
			$group = $groupManager->get('Expenses');
		}

		$userSession = $server->get(IUserSession::class);
		$user = $userSession->getUser();
		if ($group && $user && !$group->inGroup($user)) {
			$group->addUser($user);
		}

		if (!class_exists(\OCA\GroupFolders\Folder\FolderManager::class)) {
			return;
		}

		$folderManager = $server->get(\OCA\GroupFolders\Folder\FolderManager::class);
		$folderId = null;
		foreach ($folderManager->getAllFolders() as $id => $folder) {
			if ($folder->mountPoint === 'Expenses') {
				$folderId = $id;
				break;
			}
		}
		if (!$folderId) {
			$folderId = $folderManager->createFolder('Expenses');
		}

		$folderManager->addApplicableGroup($folderId, 'Expenses');

		$settingMapper = $server->get(SettingMapper::class);
		$existing = $settingMapper->getValue('groupFolderId');
		if (!$existing) {
			$settingMapper->setValue('groupFolderId', (string)$folderId);
		}
	}
}
